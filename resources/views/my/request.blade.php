@use('App\Enums\RequestStatus')
@use('App\Support\Money')
<x-shell :title="$request->name()"><p style="margin-bottom:12px"><a href="{{ route('my.requests') }}">Back to my requests</a></p>
@if (session('sent'))<div class="note green" role="status" style="margin-bottom:24px"><b>{{ $request->isReport() ? 'Report sent.' : 'Application sent.' }}</b> {{ $request->snapshot['office'] }} should review it by {{ $request->due_on->format('M j, Y') }}. Your reference number is <b class="num">{{ $request->reference }}</b>.</div>@endif
<div class="between h1row"><h1>{{ $request->name() }}</h1><x-chip :status="$request->status" /></div><p class="muted" style="margin:-16px 0 20px">{{ $request->reference }}, {{ $request->snapshot['office'] }}</p>
@switch ($request->status)
@case (RequestStatus::Returned)<div class="note amber stack"><b>The office sent this back</b><p class="pre">{{ $request->history->last()->note }}</p><a class="btn sm" href="{{ route('my.fix', $request) }}">Fix application</a></div>@break
@case (RequestStatus::ForPayment)@if ($bill)<div class="note amber between"><span>Approved. Pay <b>{{ Money::peso($bill->amount_centavos) }}</b> by {{ $bill->due_on->format('M j, Y') }} to continue.</span><a class="btn sm" href="{{ route('bill', $bill) }}">Pay now</a></div>@endif @break
@case (RequestStatus::Ready)<p class="note green">Ready at {{ $request->snapshot['office'] }}. Bring a valid ID and your reference number.</p>@break
@case (RequestStatus::Declined)<div class="note red stack"><b>The office declined this request</b><p class="pre">{{ $request->history->last()->note }}</p></div>@break
@endswitch
<div class="split block"><section><h2>Details</h2><x-answers :request="$request" />@if ($request->documents->isNotEmpty())<h2 style="margin-top:32px">Files</h2><ul class="list">@foreach ($request->documents->whereNull('replaced_at') as $d)<li><div><b>{{ $d->type }}</b><span class="muted">{{ $d->original_name }}</span></div>@if ($d->purged_at)<span class="muted">Deleted</span>@else<a href="{{ route('document', $d) }}" target="_blank" aria-label="Open {{ $d->type }}">Open</a>@endif</li>@endforeach</ul>@endif</section><section><h2>Progress</h2><x-timeline :history="$request->history" notes /></section></div></x-shell>
