@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Phân trang">
        @if ($paginator->onFirstPage())
            <span class="pagination-step is-disabled" aria-disabled="true">‹ Trước</span>
        @else
            <a class="pagination-step" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Trước</a>
        @endif
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="pagination-gap" aria-hidden="true">…</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="pagination-page is-current" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="pagination-page" href="{{ $url }}" aria-label="Trang {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
            <a class="pagination-step" href="{{ $paginator->nextPageUrl() }}" rel="next">Sau ›</a>
        @else
            <span class="pagination-step is-disabled" aria-disabled="true">Sau ›</span>
        @endif
    </nav>
@endif
