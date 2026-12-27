{{-- Searchable project list of Beranda and Proyek. Needs: $projects, $workspaces, $title, $delay --}}
@php
    // What the search box looks through, in the same order as the list
    $searchTexts = $projects->map(fn ($project) => mb_strtolower($project->title . ' ' . $project->workspace?->name . ' ' . $project->techStacks->pluck('name')->implode(' ')))->values();
@endphp

<x-dash.section :title="$title" :description="$workspaces->count() > 1 ? 'Dari seluruh workspace yang kamu ikuti' : 'Diurutkan dari yang terakhir diubah'" :padded="false" style="--d: {{ $delay }}"
    x-data="{
        q: '',
        titles: {{ Js::from($searchTexts) }},
        // Every word has to be in the title, workspace or tech stack
        match(text) { return this.q.toLowerCase().split(/\s+/).every((word) => text.includes(word)); },
        get none() { return ! this.titles.some((text) => this.match(text)); },
    }">
    @if ($projects->isNotEmpty())
        <x-slot:actions>
            <label for="project-search" class="sr-only">Cari proyek</label>
            <div class="relative w-full sm:w-64">
                <x-dash.icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-500" />
                <input id="project-search" type="search" x-model="q" x-on:keydown.escape="q = ''" maxlength="100" autocomplete="off" placeholder="Cari proyek" class="rounded-lg border border-white/10 bg-white/[0.03] py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20 w-full pl-9 pr-3">
            </div>
        </x-slot:actions>
    @endif
    <div class="p-2 sm:p-3">
        @forelse ($projects as $project)
            @php
                $hasPrd = ! empty($project->prd_markdown);
                $techNames = $project->techStacks->pluck('name');
            @endphp
            {{-- Below lg the row stacks: a straight hairline (::after) separates projects, and the status lines up under the title (pl-13 = avatar + gap) --}}
            <a href="/dashboard/projects/{{ $project->slug }}" x-show="match(titles[{{ $loop->index }}])" class="group relative flex flex-col gap-2 rounded-xl px-3 py-3 transition-colors hover:bg-white/[0.04] after:absolute after:inset-x-3 after:bottom-0 after:h-px after:bg-white/[0.06] last:after:hidden lg:flex-row lg:items-center lg:gap-4 lg:after:hidden">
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
        @if ($projects->isNotEmpty())
            <div x-show="none" style="display: none;" role="status">
                <x-dash.empty-state icon="search" title="Proyek tidak ditemukan" description="Coba kata kunci lain." :bordered="false" class="m-1" />
            </div>
        @endif
    </div>
</x-dash.section>
