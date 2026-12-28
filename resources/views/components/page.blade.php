@props(['title' => null])
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
@if (config('tanza.prototype_notice'))<meta name="robots" content="noindex">@endif
<title>{{ $title ? $title.' | ' : '' }}Tanza e-Services</title>
<meta name="theme-color" content="#0a7a45">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
@vite(['resources/css/app.css', 'resources/js/app.js'])
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
// On a slow connection, a tap can come before Livewire is ready. Hold it, then send it.
(() => {
    let ready = false, held = null;
    document.addEventListener('submit', (e) => {
        if (!ready && e.target.hasAttribute('wire:submit')) { e.preventDefault(); held = e.target; }
    }, true);
    document.addEventListener('livewire:initialized', () => { ready = true; if (held) held.requestSubmit(); });
})();
</script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
@if (config('tanza.prototype_notice'))<div class="proto"><div class="wrap"><p>Test version. Not an official website of the Municipality of Tanza.</p></div></div>@endif
{{ $slot }}
@if (session('toast'))<div class="toast flash" role="status">{{ session('toast') }}</div>@endif
</body>
</html>
