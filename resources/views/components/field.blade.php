@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'options' => null, 'required' => true, 'live' => null])
@php
    $id = 'f-'.str_replace('.', '-', $name);
    $error = $errors->first($name);
    $current = $live || $type === 'password' ? null : old($name, $value);
    $described = trim(($hint ? "$id-hint " : '').($error ? "$id-err" : ''));
    $shared = $attributes->merge(array_filter(['id' => $id, 'name' => $live ? null : $name, 'aria-describedby' => $described ?: null, 'aria-invalid' => $error ? 'true' : null, 'wire:model' => $live, 'required' => $required && ! $live]));
@endphp
<div class="field{{ $error ? ' bad' : '' }}">
<label for="{{ $id }}">{{ $label }}{{ $required ? '' : ' (optional)' }}</label>
@if ($hint)<p class="hint" id="{{ $id }}-hint">{{ $hint }}</p>@endif
@if ($options !== null)
<select {{ $shared }}><option value="">Choose one</option>@foreach ($options as $key => $text)<option value="{{ $key }}" @selected($current !== null && (string) $current === (string) $key)>{{ $text }}</option>@endforeach</select>
@elseif ($type === 'textarea')
<textarea {{ $shared }}>{{ $current }}</textarea>
@else
<input type="{{ $type }}" {{ $shared }} @if ($current !== null) value="{{ $current }}" @endif>
@endif
@if ($error)<p class="err" id="{{ $id }}-err">{{ $error }}</p>@endif
</div>
