@props(['variant' => 'secondary', 'size' => 'md', 'href' => null, 'icon' => null, 'iconRight' => null])

@php
    // sm and icon get a 40px tap target on phones and keep their compact size from sm up
    $sizes = [
        'sm' => 'h-10 gap-1.5 px-3 text-xs sm:h-8',
        'md' => 'h-10 gap-2 px-4 text-sm',
        'icon' => 'h-10 w-10 sm:h-9 sm:w-9',
    ];
    $variants = [
        'primary' => 'lp-btn-shine bg-violet-600 text-white hover:bg-violet-500 hover:shadow-[0_8px_30px_-8px_rgba(139,92,246,0.7)]',
        'secondary' => 'border border-white/10 bg-white/[0.03] text-zinc-200 hover:border-white/20 hover:bg-white/[0.06] hover:text-white',
        'ghost' => 'text-zinc-400 hover:bg-white/[0.05] hover:text-white',
        'danger' => 'border border-red-500/20 bg-red-500/10 text-red-300 hover:border-red-500/40 hover:bg-red-500/15 hover:text-red-200',
    ];
    $classes = 'inline-flex shrink-0 items-center justify-center rounded-lg font-medium transition active:scale-[0.98] disabled:pointer-events-none disabled:opacity-50 '
        . ($sizes[$size] ?? $sizes['md']) . ' ' . ($variants[$variant] ?? $variants['secondary']);
    $iconClass = $size === 'sm' ? 'h-3.5 w-3.5' : 'h-4 w-4';
@endphp

{{-- Use x-on:click / wire:click on this component (not the @click shorthand) --}}
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-dash.icon :name="$icon" :class="$iconClass" />@endif
        {{ $slot }}
        @if ($iconRight)<x-dash.icon :name="$iconRight" :class="$iconClass" />@endif
    </a>
@else
    <button {{ $attributes->merge(['type' => 'button', 'class' => $classes]) }}>
        @if ($icon)<x-dash.icon :name="$icon" :class="$iconClass" />@endif
        {{ $slot }}
        @if ($iconRight)<x-dash.icon :name="$iconRight" :class="$iconClass" />@endif
    </button>
@endif
