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

        // The user's own payments for this workspace, for the Pembayaran tab and its detail popup
        $statusLabels = ['success' => 'Berhasil', 'waiting' => 'Menunggu', 'failed' => 'Gagal'];
        $time = fn ($value) => $value ? $value->locale('id')->translatedFormat('j M Y, H:i') . ' WIB' : null;
        $qrisPayments = auth()->user()->currentWorkspace
            ? auth()->user()->currentWorkspace->payments()->where('user_id', auth()->id())->latest()->orderByDesc('id')->get()
            : collect();
        $payments = $qrisPayments->toBase()->map(function ($payment) use ($statusLabels, $time) {
            $result = $payment->result();
            $price = 'Rp ' . number_format($payment->amount, 0, ',', '.');
            $rows = array_filter([
                'Paket' => $payment->packageName(),
                'Token' => number_format($payment->tokens, 0, ',', '.') . ' token',
                'Workspace' => auth()->user()->currentWorkspace->name,
                'Metode' => 'QRIS',
                'Dibuat' => $time($payment->created_at),
                'Dibayar' => $result === 'success' ? $time($payment->paid_at) : null,
                'Batas waktu' => $result === 'waiting' ? $time($payment->expires_at) : null,
                'Alasan gagal' => $payment->failReason(),
                'ID pembayaran' => $payment->order_id,
            ]);

            return [
                'id' => $payment->id,
                'name' => $payment->packageName(),
                'price' => $price,
                'date' => $time($payment->created_at),
                'result' => $result,
                'rows' => array_map(fn ($label, $value) => compact('label', 'value'), array_keys($rows), $rows),
                'payUrl' => $result === 'waiting' ? route('payment.show', $payment->order_id) : null,
                'at' => $payment->created_at?->getTimestamp() ?? 0,
                'search' => mb_strtolower(implode(' ', [...$rows, $price, $payment->amount, $statusLabels[$result]])),
            ];
        });

        // Top ups from before QRIS have no payment row, only their token transaction. Each paid payment also wrote a
        // transaction at that moment, so those are taken out first and only the older ones are added to the list.
        $oldTopUps = $transactions->where('type', 'top_up')->where('user_id', auth()->id())->values();
        foreach ($qrisPayments->where('status', 'settlement') as $payment) {
            $own = $oldTopUps->search(fn ($trans) => (int) $trans->amount === (int) $payment->tokens
                && $trans->created_at && $payment->paid_at && abs($trans->created_at->getTimestamp() - $payment->paid_at->getTimestamp()) <= 5);
            if ($own !== false) {
                $oldTopUps->forget($own);
            }
        }
        $payments = $payments->concat($oldTopUps->map(function ($trans) use ($time) {
            $name = trim((string) preg_replace(['/^Top Up:\s*/i', '/\s*\([^()]*\)\s*$/'], '', (string) $trans->description)) ?: 'Top up token';
            $price = $trans->price ? 'Rp ' . number_format($trans->price, 0, ',', '.') : 'Tanpa harga';
            $rows = array_filter([
                'Paket' => $name,
                'Token' => number_format($trans->amount, 0, ',', '.') . ' token',
                'Workspace' => auth()->user()->currentWorkspace->name,
                'Metode' => 'Simulasi (sebelum ada QRIS)',
                'Dibayar' => $time($trans->created_at),
            ]);

            return [
                'id' => 'lama-' . $trans->id,
                'name' => $name,
                'price' => $price,
                'date' => $time($trans->created_at),
                'result' => 'success',
                'rows' => array_map(fn ($label, $value) => compact('label', 'value'), array_keys($rows), $rows),
                'payUrl' => null,
                'at' => $trans->created_at?->getTimestamp() ?? 0,
                'search' => mb_strtolower(implode(' ', [...$rows, $price, $trans->price, 'Berhasil'])),
            ];
        }))->sortByDesc('at')->values();

        // Same look as the tabs in the layout's popups
        $tabBtn = 'inline-flex h-10 min-w-0 items-center justify-center gap-1.5 rounded-lg px-2 text-xs font-medium transition sm:h-8';
        $tabOn = 'bg-violet-500/15 text-white ring-1 ring-inset ring-violet-500/30';
        $tabOff = 'text-zinc-400 hover:bg-white/[0.04] hover:text-white';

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

    <div
        x-data="{
            tab: 'tokens',
            payments: @js($payments),
            q: '',
            detail: null,
            detailOpen: false,
            get found() {
                const words = this.q.toLowerCase().split(/\s+/);
                return this.payments.filter((payment) => words.every((word) => payment.search.includes(word)));
            },
        }"
        x-on:keydown.escape.window="detailOpen = false"
        class="lp-body mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6"
    >
        <x-dash.page-header title="Analitik" description="Ringkasan proyek, tech stack, dan pemakaian token di workspace aktif." />

        <section class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4" aria-label="Ringkasan workspace">
            <x-dash.stat label="Total proyek" :value="$projectCount" unit="proyek" hint="Di workspace ini" icon="folder" />
            <x-dash.stat label="Tech stack" :value="$techStackCount" unit="teknologi" hint="Rekomendasi AI" icon="cpu" style="--d: .05s" />
            <x-dash.stat label="Roadmap" :value="$roadmapCount" unit="langkah" :hint="$roadmapHint" icon="list-checks" style="--d: .1s" />
            <x-dash.stat label="Skema database" :value="$dbTableCount" unit="tabel" hint="Rancangan AI" icon="database" style="--d: .15s" />
        </section>

        <div class="grid items-start gap-6 lg:grid-cols-3">
            {{-- Two tabs: token activity of the workspace, and the user's own payments --}}
            <x-dash.section title="Riwayat" description="Aktivitas token dan pembayaran di workspace ini, terbaru di atas" :padded="false" class="lg:col-span-2" style="--d: .2s">
                <div class="px-5 pt-5 sm:px-6">
                    <div role="tablist" aria-label="Jenis riwayat" class="grid grid-cols-2 gap-1 rounded-xl border border-white/[0.08] bg-white/[0.02] p-1">
                        @foreach (['tokens' => ['Aktivitas token', 'activity', $transactions->count()], 'payments' => ['Pembayaran', 'receipt', $payments->count()]] as $key => [$tabLabel, $tabIcon, $tabCount])
                            <button type="button" role="tab" id="history-tab-{{ $key }}" aria-controls="history-panel-{{ $key }}" x-on:click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'" class="{{ $tabBtn }}" :class="tab === '{{ $key }}' ? @js($tabOn) : @js($tabOff)">
                                <x-dash.icon :name="$tabIcon" class="h-3.5 w-3.5 shrink-0" />
                                <span class="truncate">{{ $tabLabel }}</span>
                                <span class="tabular-nums text-zinc-400">{{ number_format($tabCount, 0, ',', '.') }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                <div id="history-panel-tokens" role="tabpanel" aria-labelledby="history-tab-tokens" x-show="tab === 'tokens'">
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
                </div>

                <div id="history-panel-payments" role="tabpanel" aria-labelledby="history-tab-payments" x-show="tab === 'payments'" style="display: none;">
                    @if ($payments->isEmpty())
                        <div class="p-2 sm:p-3">
                            <x-dash.empty-state icon="receipt" title="Belum ada pembayaran" description="Pembayaran token kamu di workspace ini akan muncul di sini." :bordered="false" class="m-1">
                                <x-dash.button variant="primary" size="sm" href="/dashboard/pricing" icon="gem" wire:navigate>Top up token</x-dash.button>
                            </x-dash.empty-state>
                        </div>
                    @else
                        <div class="px-5 pt-4 sm:px-6">
                            <label for="payment-search" class="sr-only">Cari pembayaran</label>
                            <div class="relative">
                                <x-dash.icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-500" />
                                <input id="payment-search" type="search" x-model="q" x-on:keydown.escape="q = ''" maxlength="100" autocomplete="off" placeholder="Cari paket, status, tanggal, atau ID" class="w-full rounded-lg border border-white/10 bg-white/[0.03] py-2 pl-9 pr-3 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20">
                            </div>
                        </div>
                        <ul role="list" class="custom-scrollbar flex max-h-[26rem] flex-col gap-0.5 overflow-y-auto p-2 sm:p-3">
                            <template x-for="payment in found" :key="payment.id">
                                <li>
                                    <button type="button" aria-haspopup="dialog" x-on:click="detail = payment; detailOpen = true" class="group flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition-colors hover:bg-white/[0.04]">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-violet-500/20 bg-violet-500/10 text-violet-300" aria-hidden="true"><x-dash.icon name="receipt" class="h-[18px] w-[18px]" /></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-sm font-medium text-white" x-text="payment.name"></span>
                                            <span class="mt-1 block text-xs text-zinc-400" x-text="payment.price + ' · ' + payment.date"></span>
                                        </span>
                                        <x-dash.badge variant="emerald" dot class="shrink-0" x-show="payment.result === 'success'">Berhasil</x-dash.badge>
                                        <x-dash.badge variant="amber" dot class="shrink-0" x-show="payment.result === 'waiting'">Menunggu</x-dash.badge>
                                        <x-dash.badge variant="red" dot class="shrink-0" x-show="payment.result === 'failed'">Gagal</x-dash.badge>
                                        <x-dash.icon name="chevron-right" class="hidden h-4 w-4 shrink-0 text-zinc-500 transition group-hover:translate-x-0.5 group-hover:text-violet-200 sm:block" />
                                    </button>
                                </li>
                            </template>
                        </ul>
                        <div x-show="found.length === 0" style="display: none;" role="status" class="px-2 pb-2 sm:px-3 sm:pb-3">
                            <x-dash.empty-state icon="search" title="Pembayaran tidak ditemukan" description="Coba kata kunci lain." :bordered="false" />
                        </div>
                    @endif
                </div>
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

        {{-- Payment detail. Outside the revealed blocks, so "fixed" stays relative to the viewport --}}
        <div x-show="detailOpen" x-transition.opacity style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm">
            <div class="absolute inset-0" x-on:click="detailOpen = false" aria-hidden="true"></div>
            <div x-show="detailOpen" x-transition x-trap="detailOpen" role="dialog" aria-modal="true" aria-labelledby="payment-detail-title" class="relative flex max-h-[calc(100dvh_-_2rem)] w-full max-w-md flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
                <div class="flex shrink-0 items-center justify-between gap-4 border-b border-white/5 px-6 py-4">
                    <h2 id="payment-detail-title" class="lp-heading-font text-lg font-medium text-white">Detail pembayaran</h2>
                    <button type="button" x-on:click="detailOpen = false" aria-label="Tutup detail pembayaran" class="-mr-2 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-white/[0.05] hover:text-white">
                        <x-dash.icon name="x" class="h-5 w-5" />
                    </button>
                </div>
                <div class="custom-scrollbar min-h-0 flex-1 overflow-y-auto p-6">
                    <div class="flex items-center justify-between gap-4">
                        <p class="lp-heading-font text-2xl font-semibold tabular-nums text-white" x-text="detail?.price"></p>
                        <x-dash.badge variant="emerald" dot x-show="detail?.result === 'success'">Berhasil</x-dash.badge>
                        <x-dash.badge variant="amber" dot x-show="detail?.result === 'waiting'">Menunggu</x-dash.badge>
                        <x-dash.badge variant="red" dot x-show="detail?.result === 'failed'">Gagal</x-dash.badge>
                    </div>
                    <dl class="mt-5 flex flex-col gap-3.5 text-sm">
                        <template x-for="row in detail?.rows ?? []" :key="row.label">
                            <div class="flex items-start justify-between gap-4">
                                <dt class="shrink-0 text-zinc-400" x-text="row.label"></dt>
                                <dd class="min-w-0 text-right text-zinc-200 wrap-anywhere" x-text="row.value"></dd>
                            </div>
                        </template>
                    </dl>
                </div>
                <div x-show="detail?.payUrl" class="flex shrink-0 justify-end border-t border-white/5 px-6 py-4">
                    <x-dash.button variant="primary" icon="qr" href="#" x-bind:href="detail?.payUrl">Lanjut bayar</x-dash.button>
                </div>
            </div>
        </div>
    </div>
@endsection
