@props(['request'])
<dl class="sum">@foreach ($request->labelledAnswers() as $label => $answer)<div><dt>{{ $label }}</dt><dd class="pre">{{ $answer }}</dd></div>@endforeach
@if ($request->latitude !== null)<div><dt>Location</dt><dd><a href="https://www.openstreetmap.org/?mlat={{ $request->latitude }}&mlon={{ $request->longitude }}#map=18/{{ $request->latitude }}/{{ $request->longitude }}" target="_blank" rel="noopener noreferrer">{{ $request->latitude }}, {{ $request->longitude }}</a></dd></div>@endif
</dl>
