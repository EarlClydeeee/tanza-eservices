<?php

use App\Enums\RequestStatus as S;
use App\Exceptions\WorkflowException;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\Notice;
use App\Models\Service;
use App\Models\User;
use App\Services\RequestWorkflow;
use Illuminate\Database\QueryException;

beforeEach(fn () => $this->flow = app(RequestWorkflow::class));

it('rejects every status move that PLAN.md does not list', function (string $slug, S $from) {
    $staff = User::factory()->staffOf($slug)->create();
    $isReport = $slug === 'file-report';
    $allowed = (match (true) {
        $isReport => ['submitted' => ['in_review'], 'in_review' => ['completed', 'declined']],
        default => ['submitted' => ['in_review'], 'in_review' => ['for_payment', 'returned', 'declined'], 'for_payment' => ['declined'], 'ready' => ['completed']],
    })[$from->value] ?? [];
    $moves = [
        'in_review' => fn ($r) => $this->flow->startReview($r, $staff),
        'for_payment' => fn ($r) => $this->flow->approve($r, $staff),
        'returned' => fn ($r) => $this->flow->returnForFixes($r, $staff, 'Fix it'),
        'declined' => fn ($r) => $this->flow->decline($r, $staff, 'No'),
        'completed' => fn ($r) => $this->flow->complete($r, $staff),
        'ready' => fn ($r) => $this->flow->markPaid($r),
    ];
    foreach ($moves as $to => $move) {
        $request = inStatus($slug, $from);
        if (in_array($to, $allowed, true)) {
            expect($move($request)->status->value)->toBe($to);
        } else {
            expect(fn () => $move($request))->toThrow(WorkflowException::class);
            expect($request->fresh()->status)->toBe($from);
        }
    }
})->with(['civil-registry', 'file-report'])->with(S::cases());

it('writes history, audit log, and a notice with each move', function () {
    $staff = User::factory()->staffOf('tanza-id')->create();
    $request = submitRequest('tanza-id');
    $this->flow->startReview($request, $staff);
    $this->flow->returnForFixes($request, $staff, 'Secret note');
    expect($request->history()->pluck('status')->all())->toBe([S::Submitted, S::InReview, S::Returned])
        ->and(AuditLog::where('subject', $request->reference)->pluck('action')->all())->toBe(['request.submitted', 'request.in_review', 'request.returned'])
        ->and(AuditLog::where('action', 'request.returned')->first()->user_id)->toBe($staff->id)
        ->and(Notice::where('user_id', $request->user_id)->where('channel', 'app')->count())->toBe(3)
        ->and(Notice::where('message', 'like', '%Secret note%')->exists())->toBeFalse();
});

it('needs a reason to return or decline', function () {
    $staff = User::factory()->staffOf('tanza-id')->create();
    $request = inStatus('tanza-id', S::InReview);
    expect(fn () => $this->flow->returnForFixes($request, $staff, '  '))->toThrow(WorkflowException::class)
        ->and(fn () => $this->flow->decline($request, $staff, null))->toThrow(WorkflowException::class);
});

it('charges per copy, a fixed amount, an assessed amount, or nothing', function () {
    $registry = inStatus('civil-registry', S::InReview);
    $this->flow->approve($registry, User::factory()->staffOf('civil-registry')->create());
    expect($registry->bills()->sole()->amount_centavos)->toBe(45000);

    $bplo = User::factory()->staffOf('business-permit')->create();
    $permit = inStatus('business-permit', S::InReview);
    expect(fn () => $this->flow->approve($permit, $bplo))->toThrow(WorkflowException::class, 'Enter the fee');
    $this->flow->approve($permit, $bplo, null, 212550);
    expect($permit->bills()->sole()->amount_centavos)->toBe(212550);

    $free = inStatus('tanza-id', S::InReview);
    expect($this->flow->approve($free, User::factory()->staffOf('tanza-id')->create())->status)->toBe(S::Ready)->and(Bill::where('request_id', $free->id)->exists())->toBeFalse();
});

it('keeps the old fee when an administrator changes the service', function () {
    $request = inStatus('civil-registry', S::InReview);
    Service::where('slug', 'civil-registry')->update(['fee_centavos' => 99900]);
    $this->flow->approve($request, User::factory()->staffOf('civil-registry')->create());
    expect($request->bills()->sole()->amount_centavos)->toBe(45000)->and(submitRequest('civil-registry')->feeCentavos())->toBe(299700);
});

it('releases documents only to verified residents', function () {
    $staff = User::factory()->staffOf('tanza-id')->create();
    $request = inStatus('tanza-id', S::Ready, User::factory()->resident(verified: false)->create());
    expect(fn () => $this->flow->complete($request, $staff))->toThrow(WorkflowException::class, 'not verified');
    $request->user->resident->forceFill(['verified_at' => now()])->save();
    expect($this->flow->complete($request, $staff)->status)->toBe(S::Completed);
});

it('blocks staff of another office and other roles', function () {
    $request = submitRequest('tanza-id');
    foreach ([User::factory()->staffOf('civil-registry')->create(), User::factory()->admin()->create(), User::factory()->treasury()->create(), $request->user] as $user) {
        expect(fn () => $this->flow->startReview($request, $user))->toThrow(WorkflowException::class);
    }
});

it('cancels the bill when a request is declined while waiting for payment', function () {
    $staff = User::factory()->staffOf('civil-registry')->create();
    $request = inStatus('civil-registry', S::InReview);
    $this->flow->approve($request, $staff);
    $this->flow->decline($request, $staff, 'Never paid');
    expect($request->bills()->sole()->status)->toBe('void');
});

it('makes references that are hard to guess', function () {
    $references = collect(range(1, 20))->map(fn () => submitRequest('tanza-id')->reference);
    expect($references->unique())->toHaveCount(20);
    $references->each(fn ($r) => expect($r)->toMatch('/^TZ-[2-9A-HJKMNP-TV-Z]{4}-[2-9A-HJKMNP-TV-Z]{4}$/'));
});

it('never changes the audit log', function () {
    AuditLog::record('test');
    expect(fn () => AuditLog::query()->update(['action' => 'x']))->toThrow(QueryException::class, 'append only');
});
