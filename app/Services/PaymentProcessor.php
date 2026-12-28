<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Drivers\GatewayEvent;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Exceptions\WorkflowException;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The only class that marks a bill as paid. */
class PaymentProcessor
{
    public function __construct(private PaymentGateway $gateway, private RequestWorkflow $workflow) {}

    public function start(Bill $bill, ?User $user): string
    {
        if ($bill->status !== 'unpaid') {
            throw new WorkflowException('This bill is not open for payment.');
        }
        $payment = Payment::create([
            'bill_id' => $bill->id, 'user_id' => $user?->id, 'gateway' => $this->gateway->name(), 'amount_centavos' => $bill->amount_centavos,
        ]);

        return $this->gateway->checkoutUrl($payment);
    }

    /** @return string|null What happened, or null when the signature is not valid. */
    public function handleWebhook(Request $request): ?string
    {
        $event = $this->gateway->verify($request);
        if (! $event) {
            return null;
        }

        return DB::transaction(function () use ($event) {
            $isNew = WebhookEvent::query()->insertOrIgnore([
                'gateway' => $this->gateway->name(), 'event_id' => $event->id, 'payload' => json_encode($event->payload), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if (! $isNew) {
                return 'repeat';
            }
            $result = $this->apply($event);
            WebhookEvent::where('gateway', $this->gateway->name())->where('event_id', $event->id)->update(['result' => $result]);

            return $result;
        });
    }

    /** Records cash or check paid at the Treasurer's Office. */
    public function recordCounterPayment(Bill $bill, User $treasurer, string $orNumber, string $method): Payment
    {
        if ($treasurer->role !== Role::Treasury) {
            throw new WorkflowException('Only Treasury staff can record a counter payment.');
        }

        return DB::transaction(function () use ($bill, $treasurer, $orNumber, $method) {
            $bill = $this->lockBill($bill->id);
            if ($bill->status !== 'unpaid') {
                throw new WorkflowException('This bill is not open for payment.');
            }
            $payment = Payment::create([
                'bill_id' => $bill->id, 'gateway' => 'counter', 'method' => $method, 'amount_centavos' => $bill->amount_centavos,
                'status' => 'paid', 'or_number' => $orNumber, 'recorded_by' => $treasurer->id, 'paid_at' => now(),
            ]);
            AuditLog::record('payment.counter', $bill->referenceText(), ['or_number' => $orNumber, 'amount_centavos' => $bill->amount_centavos], $treasurer);
            $this->settle($bill);

            return $payment;
        });
    }

    private function apply(GatewayEvent $event): string
    {
        $found = ! Str::isUuid($event->paymentUuid) ? null : Payment::where('uuid', $event->paymentUuid)->where('gateway', $this->gateway->name())->first();
        if (! $found) {
            return 'unknown payment';
        }
        // Lock order is request, bill, payment. RequestWorkflow locks in the same order.
        $bill = $this->lockBill($found->bill_id);
        $payment = Payment::lockForUpdate()->findOrFail($found->id);

        if (in_array($payment->status, ['paid', 'review'], true)) {
            return 'already settled';
        }
        if ($event->status === 'failed') {
            $payment->update(['status' => 'failed', 'reason' => 'The payment did not go through.', 'method' => $event->method]);

            return 'failed';
        }
        if ($event->status !== 'paid') {
            return 'ignored';
        }

        $problem = match (true) {
            $event->currency !== $payment->currency => "Paid in {$event->currency}, not {$payment->currency}.",
            $event->amountCentavos !== $payment->amount_centavos || $event->amountCentavos !== $bill->amount_centavos => 'The amount paid does not match the bill.',
            $bill->status === 'paid' => 'The bill was already paid. Refund may be needed.',
            $bill->status !== 'unpaid' => 'The bill was cancelled before payment arrived. Refund may be needed.',
            default => null,
        };
        $payment->update([
            'status' => $problem ? 'review' : 'paid', 'reason' => $problem, 'gateway_reference' => $event->reference, 'method' => $event->method,
            'amount_centavos' => $event->amountCentavos, 'currency' => $event->currency, 'paid_at' => now(),
        ]);
        AuditLog::record($problem ? 'payment.review' : 'payment.paid', $bill->referenceText(), ['payment' => $payment->uuid, 'gateway_reference' => $event->reference]);
        if ($problem) {
            return 'needs review';
        }
        $this->settle($bill);

        return 'paid';
    }

    private function settle(Bill $bill): void
    {
        $bill->update(['status' => 'paid', 'paid_at' => now()]);
        if ($bill->request && $bill->request->status === RequestStatus::ForPayment) {
            $this->workflow->markPaid($bill->request);
        }
    }

    private function lockBill(int $id): Bill
    {
        $requestId = Bill::whereKey($id)->value('request_id');
        if ($requestId) {
            ServiceRequest::lockForUpdate()->findOrFail($requestId);
        }

        return Bill::with('request')->lockForUpdate()->findOrFail($id);
    }
}
