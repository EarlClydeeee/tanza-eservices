@use('App\Enums\RequestStatus')
@use('App\Support\Money')
@php
    $status = $request->status;
    $report = $request->isReport();
    $resident = $request->user->resident;
    $fee = $request->feeCentavos();
@endphp
<x-shell :title="$request->reference"><p style="margin-bottom:12px"><a href="{{ route('staff.requests') }}">Back to requests</a></p><div class="between h1row"><h1>{{ $request->name() }}</h1><x-chip :status="$status" /></div><p class="muted" style="margin:-16px 0 24px">{{ $request->reference }}, due {{ $request->due_on->format('M j, Y') }}@if ($request->isLate()) <span class="chip r">Late</span>@endif</p>
<div class="split"><div><h2 style="font-size:1.45rem">Resident</h2><dl class="sum"><div><dt>Name</dt><dd>{{ $resident->fullName() }} @if ($resident->verified_at)<span class="chip g">Verified</span>@else<span class="chip a">Not verified</span>@endif</dd></div><div><dt>Birth date</dt><dd>{{ $resident->birth_date->format('M j, Y') }}</dd></div><div><dt>Address</dt><dd>{{ $resident->address() }}</dd></div><div><dt>Contact</dt><dd>{{ $request->user->mobile }}<br>{{ $request->user->email }}</dd></div></dl>
<section class="block"><h2>Details</h2><x-answers :request="$request" /></section>
<section class="block"><h2>Files</h2>@if ($request->documents->isNotEmpty())<ul class="list">@foreach ($request->documents as $d)<li><div><b>{{ $d->type }}</b><span class="muted">{{ $d->original_name }}@if ($d->replaced_at), replaced @endif</span></div>@if ($d->purged_at)<span class="muted">Deleted</span>@else<a href="{{ route('document', $d) }}" target="_blank" aria-label="Open {{ $d->type }}">Open</a>@endif</li>@endforeach</ul><p class="small muted" style="margin-top:10px">The system records each time you open a file.</p>@else<p class="muted">No files attached.</p>@endif</section></div>
<div><h2 style="font-size:1.45rem;margin-bottom:12px">Decision</h2>
@if (in_array($status, [RequestStatus::Submitted, RequestStatus::InReview, RequestStatus::ForPayment, RequestStatus::Ready], true))
<form method="post" action="{{ route('staff.decide', $request) }}">@csrf
@if ($status === RequestStatus::Submitted)<p style="margin-bottom:14px">Start the review so the resident knows someone is working on it.</p><button class="btn" name="action" value="review">Start review</button>
@else
@if ($status === RequestStatus::ForPayment)<p class="note" style="margin-bottom:16px">Waiting for payment of {{ Money::peso($request->bills->last()->amount_centavos) }}. This moves on by itself once payment is confirmed.</p>@endif
@if ($status === RequestStatus::Ready && ! $resident->verified_at)<p class="note amber" style="margin-bottom:16px">You cannot release this yet. The Tanza ID Office must verify the resident first.</p>@endif
@if ($status === RequestStatus::InReview && ! $report)@if ($fee === null)<x-field name="fee" label="Fee in pesos" hint="Needed when you approve. Enter 0 if there is no fee." inputmode="decimal" :required="false" />@else<p style="margin-bottom:14px">Fee on approval: <b>{{ $fee ? Money::peso($fee) : 'Free' }}</b></p>@endif @endif
<x-field name="note" label="Note to resident" type="textarea" hint="Required when you return or decline." :required="false" />
<div class="row">@if ($status === RequestStatus::InReview)<button class="btn" name="action" value="{{ $report ? 'complete' : 'approve' }}">{{ $report ? 'Mark as resolved' : 'Approve' }}</button>@unless ($report)<button class="btn alt" name="action" value="return">Return for fixes</button>@endunless<button class="btn red" name="action" value="decline">Decline</button>@elseif ($status === RequestStatus::ForPayment)<button class="btn red" name="action" value="decline">Decline</button>@else<button class="btn" name="action" value="complete" @disabled(! $resident->verified_at)>Mark as released</button>@endif</div>
@endif</form>
@else<p class="muted">{{ $status === RequestStatus::Returned ? 'Waiting for the resident to send it again.' : 'This request is closed.' }}</p>@endif
<section class="block"><h2>History</h2><x-timeline :history="$request->history" notes staff /></section></div></div></x-shell>
