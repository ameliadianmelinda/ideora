{{-- Search box of the admin lists. Expects $action, $placeholder and $search. --}}
<form method="GET" action="{{ $action }}" role="search" class="flex w-full gap-2 sm:w-auto">
    <label for="admin-search" class="sr-only">{{ $placeholder }}</label>
    <div class="relative min-w-0 flex-1 sm:w-72 sm:flex-none">
        <x-dash.icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-500" />
        <input
            id="admin-search"
            type="search"
            name="q"
            value="{{ $search }}"
            maxlength="100"
            placeholder="{{ $placeholder }}"
            class="w-full rounded-lg border border-white/10 bg-white/[0.03] py-2 pl-9 pr-3 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20"
        >
    </div>
    <x-dash.button type="submit">Cari</x-dash.button>
</form>
