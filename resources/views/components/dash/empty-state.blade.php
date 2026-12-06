@props(['icon' => 'folder', 'title', 'description' => null, 'bordered' => true])

{{-- Use :bordered="false" inside an x-dash.section, which already draws the frame --}}
<div {{ $attributes->class(['flex flex-col items-center gap-3 px-6 py-12 text-center', 'rounded-xl border border-dashed border-white/10' => $bordered]) }}>
    <span class="flex h-11 w-11 items-center justify-center rounded-2xl border border-white/10 bg-white/[0.04] text-zinc-400">
        <x-dash.icon :name="$icon" class="h-5 w-5" />
    </span>
    <div>
        <p class="text-sm font-medium text-white">{{ $title }}</p>
        @if ($description)
            <p class="mx-auto mt-1 max-w-sm text-xs leading-relaxed text-zinc-400">{{ $description }}</p>
        @endif
    </div>
    @if (! $slot->isEmpty())
        <div class="mt-1">{{ $slot }}</div>
    @endif
</div>
