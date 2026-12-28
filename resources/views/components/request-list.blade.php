@props(['requests'])
<ul class="list">@foreach ($requests as $r)<li><div><a href="{{ route('my.request', $r) }}"><b>{{ $r->name() }}</b></a><span class="muted num">{{ $r->reference }}, sent {{ $r->created_at->format('M j, Y') }}</span></div><x-chip :status="$r->status" /></li>@endforeach</ul>
