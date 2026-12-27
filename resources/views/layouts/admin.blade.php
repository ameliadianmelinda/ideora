@php
    $admin = auth()->user();
    $adminInitial = mb_strtoupper(mb_substr(trim((string) $admin->name) ?: 'A', 0, 1));

    $links = [
        ['route' => 'admin.overview', 'label' => 'Ringkasan', 'icon' => 'chart'],
        ['route' => 'admin.payments', 'label' => 'Pembayaran', 'icon' => 'receipt'],
        ['route' => 'admin.tokens', 'label' => 'Kelola token', 'icon' => 'gem'],
        ['route' => 'admin.users', 'label' => 'Pengguna', 'icon' => 'users'],
        ['route' => 'admin.workspaces', 'label' => 'Workspace', 'icon' => 'layers'],
        ['route' => 'admin.projects', 'label' => 'Proyek', 'icon' => 'folder'],
        ['route' => 'admin.support', 'label' => 'Pesan bantuan', 'icon' => 'mail'],
    ];
    // Help center questions that still wait for an answer
    $openQuestions = \App\Models\Inbox::where('type', \App\Models\Inbox::TYPE_SUPPORT)->where('invitation_status', \App\Models\Inbox::SUPPORT_OPEN)->count();
    $accountActive = request()->routeIs('admin.account');

    // Same navigation styles as the dashboard sidebar (complete Tailwind class names)
    $navItem = 'group relative flex h-9 w-full items-center gap-3 rounded-lg px-2.5 text-left text-sm transition-colors';
    $navItemOn = 'bg-violet-500/[0.12] font-medium text-white';
    $navItemOff = 'text-zinc-400 hover:bg-white/[0.04] hover:text-white';
    $navIconOn = 'h-[18px] w-[18px] shrink-0 text-violet-300';
    $navIconOff = 'h-[18px] w-[18px] shrink-0 text-zinc-500 transition-colors group-hover:text-zinc-300';
    $navIndicator = 'absolute inset-y-2 left-0 w-[3px] rounded-r-full bg-violet-400';
    $pill = 'inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg px-3 text-xs font-medium transition';
    $pillOn = 'bg-violet-500/15 text-white ring-1 ring-inset ring-violet-500/30';
    $pillOff = 'text-zinc-400 hover:bg-white/[0.04] hover:text-white';
@endphp
<!DOCTYPE html>
<html lang="id" class="scroll-smooth bg-zinc-950 [color-scheme:dark] md:scroll-pt-14">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#09090b">
        <meta name="robots" content="noindex, nofollow">
        <title>@yield('title', 'Ringkasan') - Admin ideora</title>

        {{-- Fonts: Inter for text, Satoshi for headings --}}
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link rel="preconnect" href="https://cdn.fontshare.com" crossorigin>
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700" rel="stylesheet" />
        <link href="https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700&display=swap" rel="stylesheet" />
        <link rel="icon" type="image/png" href="{{ asset('assets/icon-images/ideora-icon.png') }}">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @include('partials.theme')
    </head>
    <body class="lp-body min-h-dvh bg-zinc-950 text-white antialiased">
        {{-- Turns on the lp-reveal styles and count-up numbers (motion.js) --}}
        <script>document.documentElement.classList.add('lp-js');</script>

        <a href="#main-content" class="sr-only rounded-lg bg-violet-600 px-3 py-2 text-sm font-medium text-white focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-110">Lewati ke konten utama</a>

        <div class="flex min-h-dvh">
            {{-- ================= SIDEBAR (from md) ================= --}}
            <aside aria-label="Navigasi admin" class="sticky top-0 hidden h-dvh w-64 shrink-0 flex-col border-r border-white/[0.06] bg-zinc-950 md:flex">
                <div class="flex h-14 shrink-0 items-center gap-2 border-b border-white/[0.06] px-4">
                    <a href="{{ route('admin.overview') }}" class="flex items-center gap-2 rounded-md">
                        <img src="{{ asset('assets/icon-images/ideora.png') }}" alt="ideora" class="-my-5 -ml-6 -mr-8 h-[76px] w-auto max-w-none">
                    </a>
                    <x-dash.badge variant="violet">Admin</x-dash.badge>
                </div>

                <nav class="custom-scrollbar min-h-0 flex-1 overflow-y-auto px-3 py-3" aria-label="Menu admin">
                    <ul class="flex flex-col gap-0.5">
                        @foreach ($links as $link)
                            @php $isActive = request()->routeIs($link['route'], $link['route'] . '.*'); @endphp
                            <li>
                                <a href="{{ route($link['route']) }}" @if ($isActive) aria-current="page" @endif class="{{ $navItem }} {{ $isActive ? $navItemOn : $navItemOff }}">
                                    @if ($isActive)<span class="{{ $navIndicator }}" aria-hidden="true"></span>@endif
                                    <x-dash.icon :name="$link['icon']" :class="$isActive ? $navIconOn : $navIconOff" />
                                    <span class="min-w-0 flex-1 truncate">{{ $link['label'] }}</span>
                                    @if ($link['route'] === 'admin.support' && $openQuestions > 0)
                                        <x-dash.badge variant="amber">{{ $openQuestions }}</x-dash.badge>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </nav>

                <div class="shrink-0 border-t border-white/[0.06] p-3">
                    <a href="{{ route('admin.account') }}" @if ($accountActive) aria-current="page" @endif class="{{ $navItem }} {{ $accountActive ? $navItemOn : $navItemOff }}">
                        @if ($accountActive)<span class="{{ $navIndicator }}" aria-hidden="true"></span>@endif
                        <x-dash.icon name="settings" :class="$accountActive ? $navIconOn : $navIconOff" />
                        <span class="min-w-0 flex-1 truncate">Pengaturan</span>
                    </a>

                    <div class="mt-2 flex items-center gap-3 rounded-xl border border-white/[0.06] bg-white/[0.02] p-2.5">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-violet-500/25 bg-violet-500/10 text-xs font-semibold text-violet-200" aria-hidden="true">{{ $adminInitial }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-white">{{ $admin->name }}</p>
                            <p class="truncate text-xs text-zinc-500">{{ $admin->email }}</p>
                        </div>
                        <button type="submit" form="admin-logout-form" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-red-500/10 hover:text-red-300" aria-label="Keluar dari akun admin" title="Keluar">
                            <x-dash.icon name="logout" class="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </aside>

            {{-- ================= MAIN COLUMN ================= --}}
            <div class="flex min-w-0 flex-1 flex-col">
                {{-- From md: the same top bar as the dashboard, with the theme toggle in the top right corner --}}
                <header class="sticky top-0 z-30 hidden h-14 shrink-0 items-center justify-end border-b border-white/[0.06] bg-zinc-950 px-5 md:flex">
                    <x-theme-toggle class="md:h-9 md:w-9" />
                </header>

                {{-- Phones: brand bar and a scrollable menu row instead of the sidebar --}}
                <header class="sticky top-0 z-30 border-b border-white/[0.06] bg-zinc-950/95 backdrop-blur md:hidden">
                    <div class="flex h-14 items-center justify-between gap-2 px-4">
                        <a href="{{ route('admin.overview') }}" class="flex min-w-0 items-center gap-2 rounded-md">
                            <img src="{{ asset('assets/icon-images/ideora.png') }}" alt="ideora" class="-my-5 -ml-6 -mr-8 h-[76px] w-auto max-w-none">
                            <x-dash.badge variant="violet">Admin</x-dash.badge>
                        </a>
                        <x-theme-toggle class="ml-auto h-9 w-9" />
                        <button type="submit" form="admin-logout-form" class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg px-2.5 text-xs font-medium text-zinc-400 transition hover:bg-red-500/10 hover:text-red-300">
                            <x-dash.icon name="logout" class="h-4 w-4" />
                            Keluar
                        </button>
                    </div>
                    <nav aria-label="Menu admin" class="flex gap-1 overflow-x-auto px-3 pb-2.5 [scrollbar-width:none]">
                        @foreach ($links as $link)
                            @php $isActive = request()->routeIs($link['route'], $link['route'] . '.*'); @endphp
                            <a href="{{ route($link['route']) }}" @if ($isActive) aria-current="page" @endif class="{{ $pill }} {{ $isActive ? $pillOn : $pillOff }}">
                                <x-dash.icon :name="$link['icon']" class="h-3.5 w-3.5 shrink-0" />
                                {{ $link['label'] }}
                                @if ($link['route'] === 'admin.support' && $openQuestions > 0)
                                    <x-dash.badge variant="amber">{{ $openQuestions }}</x-dash.badge>
                                @endif
                            </a>
                        @endforeach
                        <a href="{{ route('admin.account') }}" @if ($accountActive) aria-current="page" @endif class="{{ $pill }} {{ $accountActive ? $pillOn : $pillOff }}">
                            <x-dash.icon name="settings" class="h-3.5 w-3.5 shrink-0" />
                            Pengaturan
                        </a>
                    </nav>
                </header>

                <main id="main-content" tabindex="-1" class="min-w-0 flex-1 px-4 py-6 sm:px-6 md:px-8 md:py-8">
                    @if (session('success') || session('error'))
                        <div role="{{ session('success') ? 'status' : 'alert' }}" @class([
                            'mx-auto mb-6 flex w-full max-w-6xl items-start gap-3 rounded-xl border p-3.5 text-sm leading-relaxed',
                            'border-emerald-500/25 bg-emerald-500/10 text-emerald-100' => session('success'),
                            'border-red-500/25 bg-red-500/10 text-red-100' => ! session('success'),
                        ])>
                            <x-dash.icon :name="session('success') ? 'check' : 'alert'" class="mt-0.5 h-4 w-4 shrink-0" />
                            <p>{{ session('success') ?: session('error') }}</p>
                        </div>
                    @endif

                    @yield('content')
                </main>
            </div>
        </div>

        <form id="admin-logout-form" action="{{ route('logout') }}" method="POST" class="hidden">
            @csrf
        </form>
    </body>
</html>
