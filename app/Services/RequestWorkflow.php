<?php

namespace App\Services;

use App\Enums\RequestStatus;
use App\Exceptions\WorkflowException;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The only class that changes a request's status. */
class RequestWorkflow
{
    public const MAX_FEE_CENTAVOS = 1_000_000_000;

    // No 0/O, 1/I/L, or U, so a reference is easy to read aloud.
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function __construct(private Notifier $notifier) {}

    public function submit(User $user, Service $service, array $answers, string $submissionKey, ?float $latitude = null, ?float $longitude = null): ServiceRequest
    {
        if (! $service->acceptsRequests()) {
            throw new WorkflowException('This service is not accepting online requests right now.');
        }

        return DB::transaction(function () use ($user, $service, $answers, $submissionKey, $latitude, $longitude) {
            $request = new ServiceRequest;
            $request->forceFill([
                'reference' => $this->newReference(),
                'submission_key' => $submissionKey,
                'service_id' => $service->id,
                'office_id' => $service->office_id,
                'user_id' => $user->id,
                'status' => RequestStatus::Submitted,
                'answers' => $answers,
                'snapshot' => $service->snapshot(),
                'latitude' => $latitude,
                'longitude' => $longitude,
                'due_on' => WorkingDays::add(CarbonImmutable::now(), $service->processing_days),
            ])->save();
            $this->record($request, null, $user);
            $this->notifier->send($user, "We received your request {$request->reference}: {$request->name()}.", "/my/requests/{$request->reference}");

            return $request;
        });
    }

    public function resubmit(ServiceRequest $request, User $user, array $answers): ServiceRequest
    {
        return $this->move($request, RequestStatus::Submitted, $user, 'Resident sent a corrected application.', function (ServiceRequest $r) use ($answers, $user) {
            if ($r->user_id !== $user->id) {
                throw new WorkflowException('Only the resident can send this again.');
            }
            $r->answers = $answers;
            $r->due_on = WorkingDays::add(CarbonImmutable::now(), (int) $r->snapshot['processing_days']);
        });
    }

    public function startReview(ServiceRequest $request, User $staff): ServiceRequest
    {
        return $this->staffMove($request, RequestStatus::InReview, $staff);
    }

    /** Approves an application. Sends it to payment when there is a fee. */
    public function approve(ServiceRequest $request, User $staff, ?string $note = null, ?int $assessedCentavos = null): ServiceRequest
    {
        $this->authorizeStaff($request, $staff);
        if ($request->isReport()) {
            throw new WorkflowException('Reports are resolved, not approved.');
        }
        $fee = $request->feeCentavos() ?? $assessedCentavos;
        if ($fee === null || $fee < 0 || $fee > self::MAX_FEE_CENTAVOS) {
            throw new WorkflowException('Enter the fee before approving.');
        }
        if ($fee === 0) {
            return $this->move($request, RequestStatus::Ready, $staff, $note);
        }

        return $this->move($request, RequestStatus::ForPayment, $staff, $note, function (ServiceRequest $r) use ($fee) {
            Bill::create([
                'service_id' => $r->service_id,
                'request_id' => $r->id,
                'user_id' => $r->user_id,
                'label' => $r->name().' fee',
                'amount_centavos' => $fee,
                'due_on' => today()->addDays(config('tanza.payments.due_days')),
            ]);
        });
    }

    public function returnForFixes(ServiceRequest $request, User $staff, ?string $note): ServiceRequest
    {
        return $this->staffMove($request, RequestStatus::Returned, $staff, $note);
    }

    public function decline(ServiceRequest $request, User $staff, ?string $note): ServiceRequest
    {
        $this->authorizeStaff($request, $staff);

        return $this->move($request, RequestStatus::Declined, $staff, $note, function (ServiceRequest $r) {
            // A payment that arrives after this goes to Treasury for review.
            $r->bills()->where('status', 'unpaid')->update(['status' => 'void']);
        });
    }

    /** Releases a document, or resolves a report. */
    public function complete(ServiceRequest $request, User $staff, ?string $note = null): ServiceRequest
    {
        $this->authorizeStaff($request, $staff);

        return $this->move($request, RequestStatus::Completed, $staff, $note, function (ServiceRequest $r) {
            if (! $r->isReport() && ! $r->user->resident?->verified_at) {
                throw new WorkflowException('This resident is not verified yet. The Tanza ID Office must check their ID before release.');
            }
        });
    }

    /** Called only by PaymentProcessor, after it has verified the payment. */
    public function markPaid(ServiceRequest $request): ServiceRequest
    {
        return $this->move($request, RequestStatus::Ready, null, 'Payment received.', function (ServiceRequest $r) {
            if (! $r->bills()->where('status', 'paid')->exists()) {
                throw new WorkflowException('This request has no paid bill.');
            }
        }, fromPayment: true);
    }

    private function staffMove(ServiceRequest $request, RequestStatus $to, User $staff, ?string $note = null): ServiceRequest
    {
        $this->authorizeStaff($request, $staff);

        return $this->move($request, $to, $staff, $note);
    }

    private function authorizeStaff(ServiceRequest $request, User $staff): void
    {
        if (! ServiceRequest::visibleTo($staff)->whereKey($request->id)->exists() || $staff->isResident()) {
            throw new WorkflowException('This request belongs to another office.');
        }
    }

    private function move(ServiceRequest $request, RequestStatus $to, ?User $actor, ?string $note, ?callable $change = null, bool $fromPayment = false): ServiceRequest
    {
        $note = trim((string) $note) ?: null;
        if ($to->needsNote() && ! $note) {
            throw new WorkflowException('Tell the resident why.');
        }

        return DB::transaction(function () use ($request, $to, $actor, $note, $change, $fromPayment) {
            $locked = ServiceRequest::with('user.resident')->lockForUpdate()->findOrFail($request->id);
            $from = $locked->status;
            $allowed = in_array($to, $from->next($locked->isReport()), true);
            if ($from === RequestStatus::ForPayment && $to === RequestStatus::Ready && ! $fromPayment) {
                $allowed = false;
            }
            if (! $allowed) {
                throw new WorkflowException("A request that is “{$from->label()}” cannot move to “{$to->label()}”. Someone may have updated it already.");
            }
            if ($change) {
                $change($locked);
            }
            $locked->status = $to;
            $locked->closed_at = $to->isClosed() ? now() : null;
            $locked->save();
            $this->record($locked, $note, $actor, $from);
            if ($to !== RequestStatus::Submitted) {
                $this->notifier->send($locked->user, $this->message($locked), "/my/requests/{$locked->reference}");
            }

            return $locked;
        });
    }

    private function record(ServiceRequest $request, ?string $note, ?User $actor, ?RequestStatus $from = null): void
    {
        $request->history()->create(['status' => $request->status, 'note' => $note, 'user_id' => $actor?->id]);
        AuditLog::record('request.'.$request->status->value, $request->reference, array_filter(['from' => $from?->value, 'note' => $note]), $actor);
    }

    // Notes stay out of email and SMS, because they can hold personal details.
    private function message(ServiceRequest $r): string
    {
        $what = "{$r->name()} ({$r->reference})";

        return match ($r->status) {
            RequestStatus::InReview => "$what is now in review.",
            RequestStatus::Returned => "$what needs a fix. Log in to read the note from the office.",
            RequestStatus::ForPayment => "$what is approved. Log in to pay the fee.",
            RequestStatus::Ready => "$what is ready. Bring a valid ID and your reference number to {$r->snapshot['office']}.",
            RequestStatus::Declined => "$what was declined. Log in to read the reason.",
            default => $r->isReport() ? "$what was resolved." : "$what is complete.",
        };
    }

    private function newReference(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $reference = 'TZ-'.substr($code, 0, 4).'-'.substr($code, 4);
        } while (ServiceRequest::where('reference', $reference)->exists());

        return $reference;
    }
}
