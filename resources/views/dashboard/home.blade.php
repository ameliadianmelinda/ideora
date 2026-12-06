@extends('layouts.dashboard', ['activeId' => 'home'])

@section('title', 'Beranda')
@section('page_title', 'Beranda')

@section('content')
    @php
        $user = auth()->user();
        $currentWorkspace = $user->currentWorkspace;

        // Greet with the first word of the name that contains letters ("3103_ AMELIA DIAN" -> "Amelia")
        $firstName = \Illuminate\Support\Str::of($user->name)->replaceMatches('/^[^\pL]+/u', '')->trim()->before(' ')->lower()->title()->value();
    @endphp

    <div class="lp-body relative isolate mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6">
        {{-- Very subtle ambient light behind the greeting --}}
        <div class="pointer-events-none absolute inset-x-0 -top-10 -z-10 h-80 overflow-hidden" aria-hidden="true">
            <div class="lp-aurora absolute -top-28 left-1/3 h-80 w-[44rem] max-w-none -translate-x-1/2 rounded-full"></div>
        </div>

        <x-dash.page-header description="Kelola proyek aplikasi dan token AI kamu dalam satu tempat.">
            <x-slot:heading>
                <span class="lp-heading">Selamat datang kembali,</span>
                <span class="whitespace-nowrap"><span class="text-white">{{ $firstName ?: 'kamu' }}</span> <span aria-hidden="true">👋</span></span>
            </x-slot:heading>
            <x-slot:actions>
                <x-dash.button variant="primary" href="/dashboard/new" icon="plus" wire:navigate>Proyek baru</x-dash.button>
            </x-slot:actions>
        </x-dash.page-header>

        {{-- Members only show from lg up: below that the grid stays a tidy 2-up, and the count lives in Kelola workspace > Anggota --}}
        <section class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3" aria-label="Ringkasan">
            <x-dash.stat label="Total proyek" :value="$projects->count()" unit="proyek" hint="Semua workspace" icon="folder" style="--d: 0s" />
            <x-dash.stat label="Saldo token" :value="$currentWorkspace->tokens_balance ?? 0" unit="token" icon="gem" href="/dashboard/pricing" link-label="Top up" style="--d: .06s" />
            <x-dash.stat label="Anggota workspace" :value="$currentWorkspace ? $currentWorkspace->members()->count() : 0" unit="orang" :hint="$currentWorkspace ? 'Di workspace aktif' : 'Belum ada workspace'" icon="users" class="hidden lg:block" style="--d: .12s" />
        </section>

        <x-dash.section title="Proyek aktif" :description="$workspaces->count() > 1 ? 'Dari seluruh workspace yang kamu ikuti' : 'Diurutkan dari yang terakhir diubah'" :padded="false" style="--d: .18s">
            <div class="p-2 sm:p-3">
                @forelse ($projects as $project)
                    @php
                        $hasPrd = ! empty($project->prd_markdown);
                        $techNames = $project->techStacks->pluck('name');
                    @endphp
                    {{-- Below lg the row stacks: a straight hairline (::after) separates projects, and the status lines up under the title (pl-13 = avatar + gap) --}}
                    <a href="/dashboard/projects/{{ $project->slug }}" class="group relative flex flex-col gap-2 rounded-xl px-3 py-3 transition-colors hover:bg-white/[0.04] after:absolute after:inset-x-3 after:bottom-0 after:h-px after:bg-white/[0.06] last:after:hidden lg:flex-row lg:items-center lg:gap-4 lg:after:hidden">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <span class="lp-heading-font flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-violet-500/20 bg-linear-to-br from-violet-500/20 to-indigo-500/5 text-sm font-semibold text-violet-200 transition duration-300 group-hover:border-violet-400/40 group-hover:shadow-[0_0_24px_-6px_rgba(139,92,246,0.6)]">
                                {{ strtoupper(substr($project->title, 0, 1)) }}
                            </span>
                            <div class="min-w-0">
                                <div class="flex min-w-0 flex-wrap items-center gap-2">
                                    <p class="truncate text-sm font-medium text-white">{{ $project->title }}</p>
                                    @if ($workspaces->count() > 1)
                                        <span class="truncate rounded-md bg-white/[0.05] px-1.5 py-0.5 text-[11px] font-medium text-zinc-400">{{ $project->workspace->name ?? 'Personal' }}</span>
                                    @endif
                                </div>
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    @forelse ($techNames->take(3) as $techName)
                                        <span class="rounded-md border border-white/5 bg-white/[0.03] px-1.5 py-0.5 text-[11px] text-zinc-400">{{ $techName }}</span>
                                    @empty
                                        <span class="text-[11px] text-zinc-400">Tech stack belum ditentukan</span>
                                    @endforelse
                                    @if ($techNames->count() > 3)
                                        <span class="rounded-md border border-white/5 bg-white/[0.03] px-1.5 py-0.5 text-[11px] text-zinc-400">+{{ $techNames->count() - 3 }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-4 pl-13 lg:justify-end lg:pl-0">
                            <div class="flex flex-col items-start lg:items-end">
                                @if ($project->screens_count > 0)
                                    <x-dash.badge variant="violet" dot>PRD + UI</x-dash.badge>
                                @elseif ($hasPrd)
                                    <x-dash.badge variant="emerald" dot>PRD siap</x-dash.badge>
                                @else
                                    <x-dash.badge dot>Draft</x-dash.badge>
                                @endif
                                <span class="mt-1 text-[11px] text-zinc-400">{{ $project->screens_count > 0 ? $project->screens_count . ' layar UI · ' : '' }}{{ $project->updated_at?->locale('id')->diffForHumans() }}</span>
                            </div>
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-white/10 text-zinc-400 transition duration-300 group-hover:border-violet-500/40 group-hover:bg-violet-500/10 group-hover:text-violet-200" aria-hidden="true">
                                <x-dash.icon name="arrow-right" class="h-4 w-4 transition-transform duration-300 group-hover:translate-x-0.5" />
                            </span>
                        </div>
                    </a>
                @empty
                    <x-dash.empty-state icon="folder-plus" title="Belum ada proyek" description="Klik “Proyek baru” di atas, ceritakan ide aplikasimu, lalu biarkan AI menyusun PRD, tech stack, dan roadmap-nya." :bordered="false" class="m-1" />
                @endforelse
            </div>
        </x-dash.section>
    </div>
@endsection
