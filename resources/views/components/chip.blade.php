@props(['status'])
<span class="chip {{ $status->tone() }}">{{ $status->label() }}</span>
