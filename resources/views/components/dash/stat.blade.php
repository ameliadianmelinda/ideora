@props(['label', 'value', 'unit' => null, 'hint' => null, 'icon' => null, 'href' => null, 'linkLabel' => null])

{{-- Summary card. Numeric values count up when they scroll into view (resources/js/motion.js). Pass style="--d: .06s" to delay its entrance. --}}
<div {{ $attributes->merge(['class' => 'lp-reveal lp-card group relative rounded-2xl']) }}>
    <div class="lp-card-inner relative flex flex-col gap-4 p-4 sm:gap-6 sm:p-5">
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs text-zinc-400 sm:text-sm">{{ $label }}</span>
            @if ($icon)
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-white/[0.04] text-zinc-300 transition duration-300 group-hover:border-violet-500/40 group-hover:bg-violet-500/10 group-hover:text-violet-200 sm:h-9 sm:w-9">
                    <x-dash.icon :name="$icon" class="h-4 w-4 sm:h-[18px] sm:w-[18px]" />
                </span>
            @endif
        </div>
        <div>
            <p class="flex flex-wrap items-baseline gap-x-1.5">
                @if (is_numeric($value))
                    <span class="lp-heading-font text-2xl font-semibold tabular-nums text-white sm:text-3xl" data-count-to="{{ (int) round((float) $value) }}">{{ number_format((float) $value, 0, ',', '.') }}</span>
                @else
                    <span class="lp-heading-font text-2xl font-semibold text-white sm:text-3xl">{{ $value }}</span>
                @endif
                @if ($unit)
                    <span class="text-xs text-zinc-400 sm:text-sm">{{ $unit }}</span>
                @endif
            </p>
            @if ($hint || $href)
                <div class="mt-1 flex items-center justify-between gap-2 text-xs">
                    @if ($hint)
                        <span class="truncate text-zinc-400">{{ $hint }}</span>
                    @endif
                    @if ($href)
                        {{-- The invisible ::after widens the tap target to about 56x40 without moving anything; ml-auto keeps the link right-aligned when there is no hint --}}
                        <a href="{{ $href }}" wire:navigate class="relative ml-auto shrink-0 font-medium text-violet-300 transition after:absolute after:-inset-x-2 after:-inset-y-3 hover:text-violet-200">{{ $linkLabel ?? 'Lihat' }}</a>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
