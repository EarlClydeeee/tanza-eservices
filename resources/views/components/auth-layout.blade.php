@props(['title'])
<x-layout :title="$title"><div class="auth"><div class="pane"><div><h1 style="margin-bottom:18px">{{ $title }}</h1>{{ $slot }}</div></div><div class="art"><h2>One account for every municipal office</h2><x-scene box="640 0 460 270" /></div></div></x-layout>
