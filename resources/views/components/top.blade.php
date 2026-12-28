@php($user = auth()->user())
<header class="top"><div class="wrap"><x-brand />
<button class="burger" type="button" aria-expanded="false"><x-icon name="menu" />Menu</button>
<nav class="nav" aria-label="Main"><a href="{{ route('services') }}" @if (request()->routeIs('services')) aria-current="page" @endif>Services</a>
@foreach (['charter' => "Citizen's Charter", 'news' => 'News', 'track' => 'Track a request', 'contact' => 'Contact us'] as $route => $label)<a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>@endforeach
@if ($user)<form method="post" action="{{ route('logout') }}">@csrf<button class="lnk">Log out</button></form><a class="btn" href="{{ $user->homePath() }}">{{ $user->isResident() ? 'My account' : 'Staff console' }}</a>@else<a class="btn" href="{{ route('login') }}">Log in or register</a>@endif</nav></div></header>
