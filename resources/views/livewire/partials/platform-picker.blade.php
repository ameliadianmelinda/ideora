{{-- Web / Mobile choice for the UI prototype. Needs `platformChoice` in the surrounding Alpine scope. --}}
@php
    $platformCards = [
        'web' => ['label' => 'Web', 'icon' => 'monitor', 'desc' => 'Dibuka lewat browser di laptop atau komputer.'],
        'mobile' => ['label' => 'Mobile', 'icon' => 'smartphone', 'desc' => 'Tampilan aplikasi di HP (Android / iOS).'],
    ];
@endphp

<div role="radiogroup" aria-label="Pilih jenis tampilan" class="grid gap-3 sm:grid-cols-2">
    @foreach ($platformCards as $key => $card)
        <button
            type="button"
            role="radio"
            x-on:click="platformChoice = @js($key)"
            :aria-checked="platformChoice === @js($key)"
            class="relative flex items-start gap-3 rounded-xl border p-4 text-left transition"
            :class="platformChoice === @js($key) ? 'border-violet-500/50 bg-violet-500/10 ring-2 ring-violet-500/20' : 'border-white/10 bg-white/[0.02] hover:border-white/20 hover:bg-white/[0.04]'"
        >
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/10 bg-white/[0.04] text-violet-300">
                <x-dash.icon :name="$card['icon']" class="h-4 w-4" />
            </span>
            <span class="min-w-0 flex-1">
                <span class="flex flex-wrap items-center gap-2 text-sm font-medium text-white">
                    {{ $card['label'] }}
                    @if ($key === $recommended)
                        <x-dash.badge variant="violet">Disarankan</x-dash.badge>
                    @endif
                </span>
                <span class="mt-0.5 block text-xs leading-relaxed text-zinc-400">{{ $card['desc'] }}</span>
            </span>
            <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border transition" :class="platformChoice === @js($key) ? 'border-violet-400 bg-violet-500' : 'border-white/20'" aria-hidden="true">
                <span class="h-1.5 w-1.5 rounded-full bg-white" x-show="platformChoice === @js($key)"></span>
            </span>
        </button>
    @endforeach
</div>
<p class="mt-2.5 text-left text-[11px] leading-relaxed text-zinc-500">
    Saran kami <strong class="font-medium text-zinc-300">{{ $recommended === 'mobile' ? 'Mobile' : 'Web' }}</strong>,
    {{ $recommended === 'mobile' ? 'karena tech stack proyek ini untuk aplikasi HP.' : 'karena tech stack proyek ini berbasis web.' }}
</p>
