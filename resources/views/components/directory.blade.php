@props(['groups'])
<div class="dir">@foreach (\App\Models\Service::CATEGORIES as $key => $name)@if ($groups->has($key))<section><h3>{{ $name }}</h3><ul>@foreach ($groups[$key] as $service)<li><a href="{{ route('service', $service) }}"><x-icon :name="$service->icon" /><span>{{ $service->name }}</span></a></li>@endforeach</ul></section>@endif @endforeach</div>
