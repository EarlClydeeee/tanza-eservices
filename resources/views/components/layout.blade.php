@props(['title' => null])
<x-page :title="$title">
<x-top />
<main id="main">{{ $slot }}</main>
<footer class="foot"><div class="wrap"><div class="g"><div><x-brand /><p>One place to apply, pay, and follow up with municipal offices.</p></div>
<div><h2>Use the site</h2><ul><li><a href="{{ route('services') }}">All services</a></li><li><a href="{{ route('track') }}">Track a request</a></li><li><a href="{{ route('service', 'file-report') }}">File a report</a></li><li><a href="{{ route('charter') }}">Citizen's Charter</a></li></ul></div>
<div><h2>About</h2><ul><li><a href="{{ route('help') }}">Help and FAQs</a></li><li><a href="{{ route('privacy') }}">Privacy notice</a></li><li><a href="{{ route('terms') }}">Terms of use</a></li><li><a href="{{ route('staff.login') }}">Staff log in</a></li></ul></div>
<div><h2>Visit</h2><p>Municipal Hall, Tanza, Cavite 4108</p><p>Phone and email to be added</p></div></div>
@if (config('tanza.prototype_notice'))<p class="end">Test version for review. Not an official website of the Municipality of Tanza.</p>@endif</div></footer>
</x-page>
