@extends('layouts.dashboard', ['activeId' => $activeId])

@section('title', 'Analitik')
@section('page_title', 'Analitik')

@section('content')
    @php
        // Summary of the active workspace ($projects comes from the route, already scoped to it)
        $projectCount = $projects->count();
        $techStackCount = $projects->sum(fn ($p) => $p->techStacks->count());
        $roadmapCount = $projects->sum(fn ($p) => $p->roadmaps->count());
        $dbTableCount = $projects->sum(fn ($p) => $p->dbSchemas->count());
        // Average roadmap steps per project ("5,3 per proyek"); without projects there is no average to show
        $roadmapHint = $projectCount
            ? str_replace('.', ',', (string) round($roadmapCount / $projectCount, 1)) . ' per proyek'
            : 'Rencana kerja AI';

        // Token activity of the active workspace, newest first
        $transactions = auth()->user()->currentWorkspace
            ? auth()->user()->currentWorkspace->transactions()->with('user')->latest()->get()
            : collect();

        // Transaction type -> label, icon and complete Tailwind classes (never build class names dynamically).
        // The app writes: generation (new project), modification (change with AI), ui_generation (UI prototype),
        // refund (failed AI request), bonus (welcome tokens after email verification) and top_up (token purchase).
        $activityTypes = [
            'generation' => ['label' => 'Generate proyek', 'icon' => 'sparkles', 'chip' => 'border-violet-500/25 bg-violet-500/10 text-violet-300'],
            'modification' => ['label' => 'Ubah dengan AI', 'icon' => 'pencil', 'chip' => 'border-violet-500/15 bg-violet-500/5 text-violet-200'],
            'ui_generation' => ['label' => 'Generate tampilan', 'icon' => 'monitor', 'chip' => 'border-violet-500/15 bg-violet-500/5 text-violet-200'],
            'refund' => ['label' => 'Token dikembalikan', 'icon' => 'refresh', 'chip' => 'border-emerald-500/25 bg-emerald-500/10 text-emerald-300'],
            'adjustment' => ['label' => 'Penyesuaian admin', 'icon' => 'settings', 'chip' => 'border-amber-500/25 bg-amber-500/10 text-amber-300'],
            'bonus' => ['label' => 'Bonus selamat datang', 'icon' => 'sparkles', 'chip' => 'border-emerald-500/25 bg-emerald-500/10 text-emerald-300'],
            'top_up' => ['label' => 'Top up token', 'icon' => 'gem', 'chip' => 'border-emerald-500/25 bg-emerald-500/10 text-emerald-300'],
        ];
        // Unknown types get a neutral style instead of pretending to be a "create"
        $otherActivity = ['label' => 'Aktivitas lain', 'icon' => 'activity', 'chip' => 'border-white/10 bg-white/[0.04] text-zinc-400'];

        // Technology radar: every tech stack name is matched against known keywords, so a combined
        // name such as "Laravel + MySQL" counts for both. Names without a known keyword are kept as-is.
        $knownKeywords = [
            'laravel' => 'Laravel',
            'react' => 'React',
            'next' => 'Next.js',
            'astro' => 'Astro',
            'node' => 'Node.js',
            'express' => 'Express',
            'postgres' => 'PostgreSQL',
            'mysql' => 'MySQL',
            'mongo' => 'MongoDB',
            'python' => 'Python',
            'go' => 'Go',
            'vue' => 'Vue.js',
            'flutter' => 'Flutter',
            'docker' => 'Docker',
            'tailwind' => 'Tailwind CSS',
            'kotlin' => 'Kotlin',
            'typescript' => 'TypeScript',
            'javascript' => 'JavaScript',
            'java' => 'Java',
            'spring' => 'Spring Boot',
            'swift' => 'Swift',
            'firebase' => 'Firebase',
            'redis' => 'Redis',
            'php' => 'PHP',
            'ruby' => 'Ruby',
            'supabase' => 'Supabase',
            'vercel' => 'Vercel',
            'railway' => 'Railway',
            'aws' => 'AWS',
            'stripe' => 'Stripe',
            'kubernetes' => 'Kubernetes',
            'nginx' => 'Nginx',
            'django' => 'Django',
            'flask' => 'Flask',
            'angular' => 'Angular',
            'svelte' => 'Svelte',
            'figma' => 'Figma',
        ];

        // Short keywords that also occur inside other names need a stricter match:
        // "go" only as a whole word (not MongoDB, Django, Google), "java" never as part of JavaScript.
        $strictKeywords = [
            'go' => '/\bgo(?:lang)?\b/',
            'java' => '/\bjava(?!script)/',
        ];

        $allTech = [];
        foreach($projects as $p) {
            foreach($p->techStacks as $ts) {
                $nameLower = strtolower($ts->name);
                $matched = false;

                foreach ($knownKeywords as $key => $displayName) {
                    $isMatch = isset($strictKeywords[$key])
                        ? preg_match($strictKeywords[$key], $nameLower) === 1
                        : str_contains($nameLower, $key);

                    if ($isMatch) {
                        $allTech[] = $displayName;
                        $matched = true;
                    }
                }

                if (!$matched) {
                    $allTech[] = ucwords($ts->name);
                }
            }
        }

        $techCounts = array_count_values($allTech);
        arsort($techCounts);
        $totalTechCount = count($allTech) ?: 1;
        $topTech = array_slice($techCounts, 0, 5, true);
    @endphp

    <div class="lp-body mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6">
        <x-dash.page-header title="Analitik" description="Ringkasan proyek, tech stack, dan pemakaian token di workspace aktif." />

        <section class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4" aria-label="Ringkasan workspace">
            <x-dash.stat label="Total proyek" :value="$projectCount" unit="proyek" hint="Di workspace ini" icon="folder" />
            <x-dash.stat label="Tech stack" :value="$techStackCount" unit="teknologi" hint="Rekomendasi AI" icon="cpu" style="--d: .05s" />
            <x-dash.stat label="Roadmap" :value="$roadmapCount" unit="langkah" :hint="$roadmapHint" icon="list-checks" style="--d: .1s" />
            <x-dash.stat label="Skema database" :value="$dbTableCount" unit="tabel" hint="Rancangan AI" icon="database" style="--d: .15s" />
        </section>

        <div class="grid items-start gap-6 lg:grid-cols-3">
            {{-- Token activity log --}}
            <x-dash.section title="Aktivitas token" description="Pemakaian dan top up token di workspace ini, terbaru di atas" :padded="false" class="lg:col-span-2" style="--d: .2s">
                @if ($transactions->isNotEmpty())
                    <x-slot:actions>
                        <x-dash.badge>{{ number_format($transactions->count(), 0, ',', '.') }} aktivitas</x-dash.badge>
                    </x-slot:actions>
                @endif

                @if ($transactions->isEmpty())
                    <div class="p-2 sm:p-3">
                        <x-dash.empty-state icon="activity" title="Belum ada aktivitas" description="Riwayat muncul saat kamu membuat proyek, mengubahnya dengan AI, atau top up token." :bordered="false" class="m-1">
                            <x-dash.button variant="primary" size="sm" href="/dashboard/new" icon="plus" wire:navigate>Buat proyek</x-dash.button>
                        </x-dash.empty-state>
                    </div>
                @else
                    {{-- Scrolls on its own; focusable so keyboard users can scroll it too --}}
                    <div class="custom-scrollbar max-h-[30rem] overflow-y-auto px-5 py-5 sm:px-6" style="outline-offset: -2px" tabindex="0" role="region" aria-label="Riwayat aktivitas token">
                        <ol>
                            @foreach ($transactions as $trans)
                                @php
                                    // Older admin changes were stored as 'bonus' or 'generation': recognise them by their description
                                    $activity = \Illuminate\Support\Str::startsWith($trans->description, ['Penyesuaian Admin:', 'Bonus Admin:'])
                                        ? $activityTypes['adjustment']
                                        : ($activityTypes[$trans->type] ?? $otherActivity);
                                    $amount = (int) $trans->amount;
                                    $amountText = ($amount > 0 ? '+' : ($amount < 0 ? '−' : '')) . number_format(abs($amount), 0, ',', '.') . ' token';
                                    $amountClass = $amount > 0 ? 'text-emerald-300' : ($amount < 0 ? 'text-zinc-200' : 'text-zinc-400');
                                    // The amount has its own column, so drop the "(-10 Token)" the description repeats
                                    $activityTitle = trim((string) preg_replace('/\s*\(\s*[+\-−]?\s*\d[\d.,]*\s*(?:tokens?|credits?|kredit|koin|emerald)\s*\)\s*$/iu', '', (string) $trans->description));
                                    $actor = (int) $trans->user_id === (int) auth()->id() ? 'Kamu' : ($trans->user->name ?? 'Pengguna');
                                    $loggedAt = $trans->created_at?->locale('id');
                                @endphp
                                <li class="relative flex gap-3 pb-5 last:pb-0">
                                    @unless ($loop->last)
                                        <span class="absolute bottom-2 left-4 top-10 w-px -translate-x-1/2 bg-white/10" aria-hidden="true"></span>
                                    @endunless
                                    <span class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border {{ $activity['chip'] }}">
                                        <x-dash.icon :name="$activity['icon']" class="h-4 w-4" />
                                        <span class="sr-only">{{ $activity['label'] }}:</span>
                                    </span>
                                    <div class="min-w-0 flex-1 pt-1">
                                        <div class="flex items-start justify-between gap-3">
                                            <p class="min-w-0 break-words text-sm font-medium leading-snug text-white">{{ $activityTitle !== '' ? $activityTitle : $activity['label'] }}</p>
                                            <p class="shrink-0 text-sm font-medium tabular-nums {{ $amountClass }}">{{ $amountText }}</p>
                                        </div>
                                        <p class="mt-1 text-xs text-zinc-400">
                                            {{ $actor }}
                                            @if ($loggedAt)
                                                <span aria-hidden="true">·</span>
                                                <time datetime="{{ $loggedAt->toIso8601String() }}" title="{{ $loggedAt->translatedFormat('j M Y, H:i') }}">{{ $loggedAt->diffForHumans() }}</time>
                                            @endif
                                        </p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endif
            </x-dash.section>

            {{-- Technology radar: top 5 technologies as a share of everything detected --}}
            <x-dash.section title="Radar teknologi" description="Teknologi yang paling sering direkomendasikan AI" :padded="false" style="--d: .26s">
                @if (count($topTech) === 0)
                    <div class="p-2 sm:p-3">
                        <x-dash.empty-state icon="cpu" title="Belum ada data" description="Radar terisi otomatis setelah AI menyusun tech stack proyekmu." :bordered="false" class="m-1" />
                    </div>
                @else
                    <ol class="flex flex-col gap-4 p-5 sm:p-6">
                        @foreach ($topTech as $techName => $techCount)
                            @php
                                $techPercent = round(($techCount / $totalTechCount) * 100);
                            @endphp
                            <li class="group">
                                <div class="flex items-baseline justify-between gap-3">
                                    <span class="min-w-0 break-words text-sm font-medium text-zinc-200">{{ $techName }}</span>
                                    <span class="shrink-0 text-xs tabular-nums text-zinc-400">{{ $techPercent }}%</span>
                                </div>
                                <div class="mt-2 h-2 rounded-r bg-violet-500/10" aria-hidden="true">
                                    <div class="h-full rounded-r bg-violet-500 transition-colors duration-300 group-hover:bg-violet-400" style="width: {{ $techPercent }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-dash.section>
        </div>
    </div>
@endsection
