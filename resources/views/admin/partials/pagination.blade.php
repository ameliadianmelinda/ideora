{{-- Pagination of the admin tables: visible range plus "Sebelumnya" / "Berikutnya" --}}
@if ($paginator->hasPages())
    @php
        $pageBtn = 'inline-flex h-8 items-center gap-1.5 rounded-lg border px-3 text-xs font-medium transition';
        $pageOn = 'border-white/10 bg-white/[0.03] text-zinc-200 hover:border-white/20 hover:bg-white/[0.06] hover:text-white';
        $pageOff = 'cursor-not-allowed border-white/5 text-zinc-600';
        $count = fn ($value) => number_format((float) $value, 0, ',', '.');
    @endphp
    <nav aria-label="Navigasi halaman" class="flex flex-wrap items-center justify-between gap-3 border-t border-white/5 px-5 py-3 sm:px-6">
        <p class="text-xs tabular-nums text-zinc-500">{{ $count($paginator->firstItem()) }}–{{ $count($paginator->lastItem()) }} dari {{ $count($paginator->total()) }}</p>
        <div class="flex items-center gap-2">
            @if ($paginator->onFirstPage())
                <span class="{{ $pageBtn }} {{ $pageOff }}" aria-disabled="true"><x-dash.icon name="arrow-left" class="h-3.5 w-3.5" />Sebelumnya</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $pageBtn }} {{ $pageOn }}"><x-dash.icon name="arrow-left" class="h-3.5 w-3.5" />Sebelumnya</a>
            @endif

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $pageBtn }} {{ $pageOn }}">Berikutnya<x-dash.icon name="arrow-right" class="h-3.5 w-3.5" /></a>
            @else
                <span class="{{ $pageBtn }} {{ $pageOff }}" aria-disabled="true">Berikutnya<x-dash.icon name="arrow-right" class="h-3.5 w-3.5" /></span>
            @endif
        </div>
    </nav>
@endif
