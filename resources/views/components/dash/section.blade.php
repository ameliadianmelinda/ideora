@props(['title' => null, 'description' => null, 'padded' => true, 'reveal' => true])

{{-- Card-style page section with an optional header (title, description, "actions" slot). Pass style="--d: .18s" to delay its entrance. --}}
<section {{ $attributes->class(['overflow-hidden rounded-2xl border border-white/[0.08] bg-[#100f1b]', 'lp-reveal' => $reveal]) }}>
    @if ($title || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/5 px-5 py-4 sm:px-6">
            <div class="min-w-0">
                @if ($title)
                    <h2 class="lp-heading-font text-base font-medium text-white sm:text-lg">{{ $title }}</h2>
                @endif
                @if ($description)
                    <p class="mt-0.5 text-xs text-zinc-400">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    <div @class(['p-5 sm:p-6' => $padded])>
        {{ $slot }}
    </div>
</section>
