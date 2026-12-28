@use('App\Support\Money')
@php($titles = ['Your details', $isReport ? 'The report' : 'Application', $isReport ? 'Photo' : 'Documents', 'Review'])
<div>
<ol class="prog">@foreach ($titles as $i => $t)<li class="{{ $i + 1 < $step ? 'done' : '' }}" @if ($i + 1 === $step) aria-current="step" @endif>{{ $t }}</li>@endforeach</ol>
<h2 style="margin-bottom:20px" tabindex="-1" data-step-title>{{ $titles[$step - 1] }}</h2>
@error('form')<p class="note red" role="alert" style="margin-bottom:20px">{{ $message }}</p>@enderror
<form class="form" wire:submit="{{ $step === 4 ? 'submit' : 'next' }}" novalidate>
@if ($step === 1)
<p class="note" style="margin-bottom:20px">These come from your profile. <a href="{{ route('my.profile') }}">Edit profile</a></p>
<dl class="sum"><div><dt>Full name</dt><dd>{{ $user->resident->fullName() }}</dd></div><div><dt>Mobile number</dt><dd>{{ $user->mobile }}</dd></div><div><dt>Email</dt><dd>{{ $user->email }}</dd></div><div><dt>Address</dt><dd>{{ $user->resident->address() }}</dd></div></dl>
@elseif ($step === 2)
@foreach ($definition['fields'] as $f)
<div wire:key="field-{{ $f['key'] }}"><x-field :name="'answers.'.$f['key']" :live="'answers.'.$f['key']" :label="$f['label']" :type="$f['type']" :required="$f['required']" :options="match ($f['type']) { 'select' => array_combine($f['options'], $f['options']), 'barangay' => $barangays->combine($barangays)->all(), default => null }" /></div>
@endforeach
@if ($isReport && ! $requestId)<div class="field"><b>Exact location (optional)</b><p class="hint">Share this only if you are at the place now.</p><button type="button" class="btn alt sm" data-locate>Use my current location</button><p class="small" role="status" data-locate-status>@if ($latitude !== null)Location added: {{ $latitude }}, {{ $longitude }}@endif</p></div>@endif
@elseif ($step === 3)
<p style="margin-bottom:8px">{{ $isReport ? 'A photo helps the office act faster. You can skip this.' : 'Upload a clear photo or PDF of each. Up to 10 MB per file.' }}</p>
@foreach ($definition['requirements'] as $i => $r)
@php($chosen = ($files[$i] ?? null) instanceof \Illuminate\Http\UploadedFile ? $files[$i]->getClientOriginalName() : null)
<div class="up" wire:key="up-{{ $i }}"><div><b>{{ $r['label'] }}</b>@if ($r['optional']) <span class="muted">(optional)</span>@endif<p class="small muted" id="dn{{ $i }}"><span wire:loading.remove wire:target="files.{{ $i }}">{{ $chosen ?? (isset($uploaded[$r['label']]) ? 'Sent earlier: '.$uploaded[$r['label']] : 'No file yet') }}</span><span wire:loading wire:target="files.{{ $i }}">Uploading…</span></p></div>
<div class="row">@if ($chosen)<button type="button" class="txt" wire:click="removeFile({{ $i }})" aria-label="Remove {{ $chosen }}">Remove</button>@endif<label class="btn alt sm"><x-icon name="upload" />{{ $chosen || isset($uploaded[$r['label']]) ? 'Replace' : 'Choose file' }}<span class="sr"> for {{ $r['label'] }}</span><input class="sr" type="file" wire:model="files.{{ $i }}" accept="image/jpeg,image/png,image/webp,application/pdf" aria-describedby="dn{{ $i }}"></label></div>
@error("files.$i")<p class="err" role="alert">{{ $message }}</p>@enderror</div>
@endforeach
@else
<dl class="sum">@foreach ($definition['fields'] as $f)<div><dt>{{ $f['label'] }}</dt><dd class="pre">{{ $answers[$f['key']] }}</dd></div>@endforeach
<div><dt>Files</dt><dd>@php($names = [])@foreach ($definition['requirements'] as $i => $r)@php($n = ($files[$i] ?? null) instanceof \Illuminate\Http\UploadedFile ? $files[$i]->getClientOriginalName() : ($uploaded[$r['label']] ?? null))@if ($n)@php($names[] = $n)<div style="display:block;border:0;padding:0">{{ $r['label'] }}: {{ $n }}</div>@endif @endforeach @if (! $names)None @endif</dd></div>
@unless ($isReport)<div><dt>Fee</dt><dd>@switch ($definition['fee_type'])@case ('fixed'){{ Money::peso($definition['fee_centavos']) }}, after approval @break @case ('per_copy'){{ Money::peso($definition['fee_centavos'] * (int) $answers['number_of_copies']) }}, after approval @break @case ('assessed')The office sets this on approval @break @default Free @endswitch</dd></div>@endunless</dl>
<div style="margin-top:20px"><x-check name="confirmed" live="confirmed">The information I gave is true and complete.</x-check></div>
@endif
<div class="row" style="margin-top:28px">@if ($step > 1)<button type="button" class="btn alt" wire:click="back">Back</button>@endif<button class="btn" wire:loading.attr="disabled">{{ $step < 4 ? 'Continue' : ($requestId ? 'Send again' : ($isReport ? 'Send report' : 'Submit application')) }}</button></div>
</form></div>
