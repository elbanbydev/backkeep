<div class="pager">
    <div>
        @if ($paginator->total() > 0)
            Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}
        @else
            Nothing to show
        @endif
    </div>
    <div class="row-actions">
        @if ($paginator->onFirstPage())
            <span class="btn small" style="opacity:.5">Previous</span>
        @else
            <a class="btn small" href="{{ $paginator->previousPageUrl() }}">Previous</a>
        @endif
        <span class="btn small" style="border:0;background:transparent;color:var(--muted)">Page {{ $paginator->currentPage() }} of {{ max(1, $paginator->lastPage()) }}</span>
        @if ($paginator->hasMorePages())
            <a class="btn small" href="{{ $paginator->nextPageUrl() }}">Next</a>
        @else
            <span class="btn small" style="opacity:.5">Next</span>
        @endif
    </div>
</div>
