@props(['variant' => 'neutral', 'dot' => false])

@php
    $variants = [
        'neutral' => 'border-white/10 bg-white/[0.04] text-zinc-300',
        'violet' => 'border-violet-500/25 bg-violet-500/10 text-violet-200',
        'emerald' => 'border-emerald-500/25 bg-emerald-500/10 text-emerald-300',
        'amber' => 'border-amber-500/25 bg-amber-500/10 text-amber-300',
        'red' => 'border-red-500/25 bg-red-500/10 text-red-300',
    ];
    $dots = [
        'neutral' => 'bg-zinc-400',
        'violet' => 'bg-violet-400',
        'emerald' => 'bg-emerald-400',
        'amber' => 'bg-amber-400',
        'red' => 'bg-red-400',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-medium ' . ($variants[$variant] ?? $variants['neutral'])]) }}>
    @if ($dot)
        <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dots[$variant] ?? $dots['neutral'] }}"></span>
    @endif
    {{ $slot }}
</span>
