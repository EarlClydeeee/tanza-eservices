@props(['title', 'text' => null, 'crumbs' => []])
<div class="ph"><div class="wrap">
@if ($crumbs)
<nav class="crumb" aria-label="Breadcrumb"><a href="/">Home</a>@foreach ($crumbs as $label => $href)<x-icon name="chevron-right" />@if ($href)<a href="{{ $href }}">{{ $label }}</a>@else<span>{{ $label }}</span>@endif @endforeach</nav>
@endif
<h1>{{ $title }}</h1>
@if ($text)<p>{{ $text }}</p>@endif
</div></div>
