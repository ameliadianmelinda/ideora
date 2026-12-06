<div class="ml-[18px] mt-0.5 flex flex-col gap-0.5 border-l border-white/[0.06] pb-1 pl-2">
    @if (auth()->user()->currentWorkspace)
        @php
            $onNewProjectPage = request()->is('dashboard/new');
            $sidebarProjects = auth()->user()->currentWorkspace->projects()->get();
        @endphp

        {{-- The only "new project" entry in the shell; it sits inside the collapsed list so it never doubles the page's own button --}}
        <a href="/dashboard/new" wire:navigate @if ($onNewProjectPage) aria-current="page" @endif @class([
            'flex h-10 items-center gap-2.5 rounded-lg px-2 text-[13px] font-medium transition-colors md:h-8',
            'bg-violet-500/[0.12] text-white' => $onNewProjectPage,
            'text-violet-300 hover:bg-violet-500/[0.08] hover:text-violet-200' => ! $onNewProjectPage,
        ])>
            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md border border-dashed border-violet-400/40">
                <x-dash.icon name="plus" class="h-3 w-3" stroke="2.2" />
            </span>
            <span class="truncate">Proyek baru</span>
        </a>

        @foreach ($sidebarProjects as $p)
            @php
                $isCurrentProject = $currentSlug === $p->slug;
            @endphp
            <a href="/dashboard/projects/{{ $p->slug }}" wire:navigate wire:key="sidebar-project-{{ $p->id }}" title="{{ $p->title }}" @if ($isCurrentProject) aria-current="page" @endif @class([
                'flex h-10 items-center gap-2.5 rounded-lg px-2 text-[13px] transition-colors md:h-8',
                'bg-violet-500/[0.12] font-medium text-white' => $isCurrentProject,
                'text-zinc-400 hover:bg-white/[0.04] hover:text-white' => ! $isCurrentProject,
            ])>
                <span class="lp-heading-font flex h-5 w-5 shrink-0 items-center justify-center rounded-md border border-violet-500/20 bg-violet-500/10 text-[10px] font-semibold text-violet-200" aria-hidden="true">{{ mb_strtoupper(mb_substr($p->title, 0, 1)) }}</span>
                <span class="truncate">{{ $p->title }}</span>
            </a>
        @endforeach
    @endif
</div>
