@props(['pages'])
@if ($pages->hasPages())
<nav class="pager" aria-label="Pages">@if ($pages->onFirstPage())<span></span>@else<a class="btn alt sm" href="{{ $pages->previousPageUrl() }}" rel="prev">Previous</a>@endif<span class="muted">Page {{ $pages->currentPage() }} of {{ $pages->lastPage() }}</span>@if ($pages->hasMorePages())<a class="btn alt sm" href="{{ $pages->nextPageUrl() }}" rel="next">Next</a>@else<span></span>@endif</nav>
@endif
