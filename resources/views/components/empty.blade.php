@props(['title', 'text', 'href' => null, 'action' => null])
<div class="empty"><h2>{{ $title }}</h2><p>{{ $text }}</p>@if ($href)<a class="btn" href="{{ $href }}">{{ $action }}</a>@endif</div>
