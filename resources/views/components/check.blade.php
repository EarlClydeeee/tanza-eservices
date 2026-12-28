@props(['name', 'checked' => false, 'live' => null])
<label class="chk{{ $errors->has($name) ? ' bad' : '' }}"><input type="checkbox" value="1" @if ($live) wire:model="{{ $live }}" @else name="{{ $name }}" @checked($checked) @endif><span>{{ $slot }}</span></label>
@error($name)<p class="err">{{ $message }}</p>@enderror
