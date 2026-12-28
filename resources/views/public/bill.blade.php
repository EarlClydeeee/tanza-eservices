@use('App\Support\Money')
<x-layout title="Payment">
@if ($bill->status === 'paid')
<div class="wrap body"><div class="receipt stack"><h1>Payment received</h1><p class="note amber"><b>This is a payment record.</b> It is not an official receipt.</p><dl class="sum"><div><dt>For</dt><dd>{{ $bill->label }}</dd></div><div><dt>Reference</dt><dd>{{ $bill->referenceText() }}</dd></div>@if ($bill->period)<div><dt>Period</dt><dd>{{ $bill->period }}</dd></div>@endif<div><dt>Date</dt><dd>{{ $bill->paid_at->format('M j, Y, g:i A') }}</dd></div><div><dt>Amount</dt><dd><b>{{ Money::peso($bill->amount_centavos) }}</b></dd></div></dl></div><div class="row noprint" style="margin-top:24px"><button class="btn alt" type="button" data-print><x-icon name="printer" />Print</button>@if ($bill->request)<a class="btn" href="{{ route('my.request', $bill->request) }}">Back to request</a>@else<a class="btn" href="/">Done</a>@endif</div></div>
@else
<x-head title="Payment" :crumbs="['Payment' => null]" /><div class="wrap body split"><div class="stack">
@if (session('error'))<p class="note red" role="alert">{{ session('error') }}</p>@endif
@if ($latest?->status === 'review')<p class="note amber" role="status">We received a payment that needs checking by the Treasurer’s Office. Do not pay again. They will contact you.</p>
@elseif ($bill->status === 'void')<p class="note">This bill was cancelled. There is nothing to pay.</p>
@else
@if ($latest?->status === 'failed')<p class="note red" role="alert">Your last payment did not go through. No fee was recorded. You can try again.</p>@endif
@if ($latest?->status === 'pending')<p class="note amber" role="status">If you just paid, we are waiting for the payment provider to confirm it. <a href="{{ route('bill', $bill) }}">Check again</a> before paying twice.</p>@endif
<h2>Pay online</h2><p>You will go to our payment provider to choose e-wallet, card, or bank. We never see or keep your card details.</p><form method="post" action="{{ route('bill.pay', $bill) }}">@csrf<button class="btn">Pay {{ Money::peso($bill->amount_centavos) }}</button></form><h2>Pay in person</h2><p>Bring the reference number to the Municipal Treasurer’s Office.</p>
@endif</div><aside class="call"><h2>Summary</h2><dl><div><dt>For</dt><dd>{{ $bill->label }}</dd></div><div><dt>Reference</dt><dd>{{ $bill->referenceText() }}</dd></div><div><dt>Due</dt><dd>{{ $bill->due_on->format('M j, Y') }}</dd></div><div><dt>Total</dt><dd>{{ Money::peso($bill->amount_centavos) }}</dd></div></dl></aside></div>
@endif</x-layout>
