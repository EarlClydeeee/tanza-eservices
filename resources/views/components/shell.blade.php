@props(['title'])
@php
    $user = auth()->user();
    $unread = $user->isResident() ? $user->notices()->where('channel', 'app')->whereNull('read_at')->count() : 0;
    $items = match ($user->role) {
        \App\Enums\Role::Resident => [['/my', 'Overview', 'icon:layout-dashboard'], ['/my/requests', 'Requests', 'icon:inbox'], ['/my/payments', 'Payments', 'icon:credit-card'], ['/my/notifications', 'Notifications', 'icon:bell'], ['/my/profile', 'Profile', 'icon:settings'], ['/my/documents', 'Documents', 'icon:folder']],
        \App\Enums\Role::Staff => array_merge([['/staff', 'Overview', 'icon:layout-dashboard'], ['/staff/requests', 'Requests', 'icon:inbox']], $user->canVerifyResidents() ? [['/residents', 'Residents', 'icon:users']] : []),
        \App\Enums\Role::Treasury => [['/treasury', 'Bills', 'icon:credit-card'], ['/treasury/daily', 'Daily report', 'icon:calendar'], ['/treasury/import', 'Import bills', 'icon:upload']],
        \App\Enums\Role::Admin => [['/admin', 'Overview', 'icon:layout-dashboard'], ['/admin/staff', 'Staff accounts', 'icon:users'], ['/residents', 'Residents', 'icon:id-card'], ['/admin/services', 'Services', 'icon:settings'], ['/admin/announcements', 'Announcements', 'icon:megaphone'], ['/admin/audit', 'Audit log', 'icon:file-text']],
    };
    $path = '/'.request()->path();
    $isCurrent = fn ($href) => $path === $href || (substr_count($href, '/') > 1 && str_starts_with($path, $href.'/'));
@endphp
<x-page :title="$title">
<x-top />
<div class="shell"><nav class="side {{ $user->isResident() ? 'res' : 'staff' }}" aria-label="Account"><ul>@foreach ($items as [$href, $label, $icon])<li><a href="{{ $href }}" @if ($isCurrent($href)) aria-current="page" @endif><x-icon :name="substr($icon, 5)" /><span>{{ $label }}</span>@if ($label === 'Notifications' && $unread)<span class="badge">{{ $unread }}<span class="sr"> unread</span></span>@endif</a></li>@endforeach</ul></nav>
<main id="main" class="pane-m">@if (session('error'))<p class="note red" role="alert" style="margin-bottom:24px">{{ session('error') }}</p>@endif{{ $slot }}</main></div>
@if ($user->isResident())<nav class="bottom" aria-label="Account shortcuts">@foreach (array_slice($items, 0, 5) as [$href, $label, $icon])<a href="{{ $href }}" @if ($isCurrent($href)) aria-current="page" @endif><x-icon :name="substr($icon, 5)" /><span>{{ $label === 'Notifications' ? 'Alerts' : $label }}</span></a>@endforeach</nav>@endif
</x-page>
