<x-layout :title="$service->name"><x-head :title="$service->name" :text="$service->description" :crumbs="['Services' => route('services'), $service->name => null]" />
@php
    $open = $service->acceptsRequests() || $service->acceptsBills();
    $steps = match (true) {
        ! $open => ['Prepare the requirements.', 'Visit the office during office hours.', 'Ask the staff about the next steps.'],
        $service->kind === 'report' => ['Tell us what happened and where.', 'Get a reference number.', 'Track the action taken by the office.'],
        $service->kind === 'pay' => ['Enter your account number.', 'Check the amount.', 'Choose how to pay. Your payment record stays online.'],
        default => ['Log in or create an account.', 'Fill in the form and upload your documents.', 'Wait for the office to review your request.', $service->fee_type === 'free' ? 'Claim your document when you are notified.' : 'Pay the fee online after approval, then claim your document.'],
    };
@endphp
<div class="wrap body detail"><div class="stack" style="--gap:36px">
@unless ($open)<p class="note amber">This service is not online yet. Visit the office to apply.</p>@endunless
@if ($service->kind !== 'report' && $service->requirements)<section><h2>What to prepare</h2><ul class="checks" style="margin-top:10px">@foreach ($service->requirements as $r)<li><x-icon name="check" />{{ $r['label'] }}</li>@endforeach</ul></section>@endif
<section><h2>What to do</h2><ol class="olist" style="margin-top:10px">@foreach ($steps as $step)<li>{{ $step }}</li>@endforeach</ol></section>
@if ($related->isNotEmpty())<section><h2>Related services</h2><div class="dir" style="display:block;margin-top:8px">@foreach ($related as $r)<a href="{{ route('service', $r) }}"><x-icon :name="$r->icon" />{{ $r->name }}</a>@endforeach</div></section>@endif
<x-sample /></div>
<aside class="facts" aria-label="Service facts"><dl><div><dt>Office</dt><dd>{{ $service->office->name }}</dd></div>@if ($service->office->location)<div><dt>Location</dt><dd>{{ $service->office->location }}</dd></div>@endif @if ($service->office->phone)<div><dt>Phone</dt><dd>{{ $service->office->phone }}</dd></div>@endif<div><dt>Processing time</dt><dd>{{ $service->timeText() }}</dd></div><div><dt>Fee</dt><dd>{{ $service->feeText() }}</dd></div></dl>
@if ($service->acceptsRequests())<a class="btn" href="{{ route('apply', $service) }}">{{ $service->isReport() ? 'Start report' : 'Start application' }}</a>@elseif ($service->acceptsBills())<a class="btn" href="{{ route('bill.lookup', $service) }}">Look up my bill</a>@else<p class="muted">Not available online</p>@endif</aside></div></x-layout>
