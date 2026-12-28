@props(['history', 'notes' => false, 'staff' => false])
<ol class="tl">@foreach ($history as $item)<li><b>{{ $item->status->label() }}</b><span class="muted">{{ $item->created_at->format('M j, Y, g:i A') }}@if ($staff && $item->user), {{ $item->user->name }}@endif</span>@if ($notes && $item->note)<p class="pre">{{ $item->note }}</p>@endif</li>@endforeach</ol>
