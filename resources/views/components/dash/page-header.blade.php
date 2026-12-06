@props(['title' => null, 'description' => null, 'eyebrow' => null])

{{-- Page title block: optional eyebrow, title (or a custom "heading" slot), description and an "actions" slot on the right --}}
<header data-reveal="text" {{ $attributes->merge(['class' => 'lp-reveal flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div class="min-w-0">
        @if ($eyebrow)
            <p class="mb-2 text-xs font-medium uppercase tracking-wider text-violet-300/80">{{ $eyebrow }}</p>
        @endif
        <h1 class="lp-heading-font text-2xl font-medium tracking-tight text-white sm:text-3xl">
            @isset($heading)
                {{ $heading }}
            @else
                {{ $title }}
            @endisset
        </h1>
        @if ($description)
            <p class="mt-1.5 max-w-2xl text-sm leading-relaxed text-zinc-400">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</header>
