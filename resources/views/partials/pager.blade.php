@if ($paginator->hasPages())
    @if ($paginator->onFirstPage())
        <span class="meta">Previous</span>
    @else
        <a href="{{ $paginator->previousPageUrl() }}">Previous</a>
    @endif
    <span class="active">{{ $paginator->currentPage() }}</span>
    @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}">Next</a>
    @else
        <span class="meta">Next</span>
    @endif
@endif
