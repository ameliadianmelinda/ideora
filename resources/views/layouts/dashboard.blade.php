@php
    $user = auth()->user();
    $currentWorkspace = $user->currentWorkspace;
    $workspaces = $user->workspaces;
    $isOwner = $currentWorkspace && $currentWorkspace->owner_id === auth()->id();
    $members = $currentWorkspace ? $currentWorkspace->members : collect();
    $pendingInvites = $isOwner
        ? \App\Models\Inbox::where('workspace_id', $currentWorkspace->id)
            ->where('type', 'invitation')
            ->where('invitation_status', 'pending')
            ->with('user')
            ->get()
        : collect();
    $workspaceOwnerName = $currentWorkspace?->owner?->name ?? 'Pengguna';
    $tokenBalance = (int) ($currentWorkspace->tokens_balance ?? 0);
    $editCost = \App\Services\ProjectStudio::EDIT_COST; // tokens per change sent from the project chat
    $unreadCount = $user->inboxes()->where('unread', true)->count();

    // Active navigation item. /dashboard/new and project pages belong to "Proyek".
    $activeId = $activeId ?? '';
    $inProjects = request()->is('dashboard/new') || request()->is('dashboard/projects/*');

    // Focus mode (project studio): no top bar, the sidebar is a slide-over that starts closed.
    // The page provides its own header with a button that toggles `sidebarOpen`.
    $focusMode = View::hasSection('focus_mode');

    $mainLinks = [
        ['id' => 'home', 'label' => 'Beranda', 'href' => '/dashboard', 'icon' => 'home', 'badge' => 0],
        ['id' => 'inbox', 'label' => 'Inbox', 'href' => '/dashboard/inbox', 'icon' => 'inbox', 'badge' => $unreadCount],
    ];
    $workspaceLinks = [
        ['id' => 'analytics', 'label' => 'Analitik', 'href' => '/dashboard/analytics', 'icon' => 'chart', 'badge' => 0],
        ['id' => 'pricing', 'label' => 'Token & harga', 'href' => '/dashboard/pricing', 'icon' => 'gem', 'badge' => 0],
    ];

    // Short answers in the help popup
    $faqs = [
        ['q' => 'Apakah token bisa kedaluwarsa?', 'a' => 'Tidak. Token tetap tersimpan di workspace-mu selama workspace itu tidak dihapus.'],
        ['q' => 'AI-nya gagal, apakah tokenku kembali?', 'a' => 'Ya. Kalau proyek baru gagal dibuat AI, token tidak dipotong. Kalau revisi lewat chat gagal, ' . $editCost . ' token otomatis dikembalikan. Layar tampilan yang gagal bisa diulang gratis.'],
        ['q' => 'Bagaimana cara merevisi proyek?', 'a' => 'Buka proyeknya, lalu tulis perubahan yang kamu mau di chat, misalnya: "tambahkan kolom telepon di tabel users". Setiap pesan memakai ' . $editCost . ' token. Mengganti judul atau deskripsi gratis, lewat menu titik tiga (⋯).'],
        ['q' => 'Bagaimana cara mengundang anggota?', 'a' => 'Buka Kelola workspace di menu samping, pilih tab Anggota, lalu masukkan email temanmu. Dia harus sudah punya akun ideora, dan undangannya muncul di Inbox-nya. Hanya pemilik workspace yang bisa mengundang.'],
        ['q' => 'Kenapa halaman proyekku kosong?', 'a' => 'Cek koneksimu, lalu muat ulang halaman. Kalau proyeknya tidak ada di menu samping, buka Beranda. Di sana tampil proyek dari semua workspace-mu.'],
    ];

    // First letter for avatars, skipping leading digits/symbols ("3103_ Amelia" -> "A")
    $initialOf = function ($name) {
        $name = trim((string) $name);
        $letters = preg_replace('/^[^\pL]+/u', '', $name);
        $letter = mb_substr(($letters !== null && $letters !== '') ? $letters : $name, 0, 1);

        return $letter === '' ? '?' : mb_strtoupper($letter);
    };
    $roleLabel = fn ($role) => match ($role) {
        'owner' => 'Pemilik',
        'member' => 'Anggota',
        default => ucfirst((string) $role),
    };

    // Shared class strings (complete Tailwind class names; see .claude/skills/ideora-ui).
    // Controls are 40px tall on phones (touch targets) and return to their compact size from sm:/md: up.
    $navItem = 'group relative flex h-10 w-full items-center gap-3 rounded-lg px-2.5 text-left text-sm transition-colors md:h-9';
    $navItemOn = 'bg-violet-500/[0.12] font-medium text-white';
    $navItemOff = 'text-zinc-400 hover:bg-white/[0.04] hover:text-white';
    $navIconOn = 'h-[18px] w-[18px] shrink-0 text-violet-300';
    $navIconOff = 'h-[18px] w-[18px] shrink-0 text-zinc-500 transition-colors group-hover:text-zinc-300';
    $navIndicator = 'absolute inset-y-2 left-0 w-[3px] rounded-r-full bg-violet-400';

    $modalOverlay = 'fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm';
    $confirmOverlay = 'fixed inset-0 z-100 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm';
    $modalPanel = 'relative flex max-h-[calc(100dvh_-_2rem)] w-full flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl';
    $modalHead = 'flex shrink-0 items-start justify-between gap-4 px-5 pt-5 sm:px-6 sm:pt-6';
    $modalTitle = 'lp-heading-font text-lg font-medium text-white';
    $modalBody = 'custom-scrollbar min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-6';
    $modalFoot = 'flex shrink-0 justify-end gap-2 border-t border-white/5 px-5 py-4 sm:px-6';
    $closeBtn = '-mr-2.5 -mt-2 inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-white/[0.06] hover:text-white sm:-mr-1.5 sm:-mt-1 sm:h-8 sm:w-8';
    $dangerTile = 'hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-red-500/20 bg-red-500/10 text-red-300 sm:flex';

    $tabList = 'grid gap-1 rounded-xl border border-white/[0.08] bg-white/[0.02] p-1';
    $tabBtn = 'inline-flex h-10 min-w-0 items-center justify-center gap-1.5 rounded-lg px-2 text-xs font-medium transition sm:h-8';
    $tabOn = 'bg-violet-500/15 text-white ring-1 ring-inset ring-violet-500/30';
    $tabOff = 'text-zinc-400 hover:bg-white/[0.04] hover:text-white';

    $label = 'mb-1.5 block text-xs font-medium text-zinc-300';
    $input = 'w-full rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20';
    $sectionTitle = 'text-sm font-medium text-white';
    $sectionDesc = 'mt-0.5 text-xs leading-relaxed text-zinc-400';
    $listBox = 'divide-y divide-white/[0.06] overflow-hidden rounded-xl border border-white/10 bg-white/[0.02]';
    $iconTile = 'flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border';
    $helpIcon = 'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-violet-500/25 bg-violet-500/10 text-violet-200';
    $stepNum = 'mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-white/10 bg-white/[0.04] text-[11px] font-medium text-zinc-300';
    $avatar = 'h-8 w-8 shrink-0 rounded-full border border-white/10';
    $rowDangerBtn = 'inline-flex h-8 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-red-500/20 bg-red-500/10 px-2.5 text-xs font-medium text-red-300 transition hover:border-red-500/40 hover:bg-red-500/15 hover:text-red-200';
@endphp
<!DOCTYPE html>
<html lang="id" class="scroll-smooth bg-zinc-950 [color-scheme:dark]">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#09090b">
        <title>@yield('title', 'Dashboard') - ideora</title>

        {{-- A desktop sidebar the user collapsed (toggleSidebar) stays hidden from the first paint of a full page load:
             while <html data-sidebar="closed">, app.css hides #dashboard-sidebar from md up. init() removes the marker,
             since Alpine's :class does the same from then on (wire:navigate starts Alpine before painting). --}}
        @unless ($focusMode)
            <script>try { if (localStorage.getItem('ideora.sidebar') === 'closed') document.documentElement.dataset.sidebar = 'closed'; } catch (e) {}</script>
        @endunless

        {{-- Fonts: Inter for text, Satoshi for headings --}}
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link rel="preconnect" href="https://cdn.fontshare.com" crossorigin>
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600|inter:400,500,600,700" rel="stylesheet" />
        <link href="https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700&display=swap" rel="stylesheet" />
        <link rel="icon" type="image/png" href="{{ asset('assets/icon-images/ideora-icon.png') }}">

        {{-- Livewire (bundles Alpine.js) --}}
        @livewireStyles

        {{-- Styles / Scripts --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @include('partials.theme')
    </head>
    {{--
        Shell state. Pages and modals refer to these names (e.g. pricing reads activeWorkspace).
        On desktop a collapsed sidebar is remembered in localStorage ('ideora.sidebar'), since wire:navigate
        rebuilds this state on every page. The phone menu and focus mode always start closed.
    --}}
    <body
        x-data="{
            focusMode: @js($focusMode),
            sidebarOpen: window.innerWidth >= 768 && ! @js($focusMode),
            isDesktop: window.innerWidth >= 768,
            activeWorkspace: @js($currentWorkspace->name ?? 'Personal Workspace'),
            settingsModalOpen: @js($errors->getBag('password')->any() || session('password_cleared')),
            createWorkspaceModalOpen: false,
            manageWorkspaceModalOpen: false,
            deleteWorkspaceModalOpen: false,
            leaveWorkspaceModalOpen: false,
            deleteConfirmText: '',
            // A failed password change reopens Settings on the Akun tab with its errors
            activeSettingsTab: @js(($errors->getBag('password')->any() || session('password_cleared')) ? 'account' : 'general'),
            activeManageTab: 'tokens',
            helpModalOpen: false,
            activeHelpTab: 'guide',
            cancelInviteModalOpen: false,
            cancelInviteId: null,
            cancelInviteName: '',
            kickMemberModalOpen: false,
            kickMemberUrl: '',
            kickMemberName: '',
            darkMode: document.documentElement.dataset.theme !== 'light',
            init() {
                if (this.sidebarOpen && ! this.sidebarRemembered()) this.sidebarOpen = false;
                // First-paint marker from the <head> script; the sidebar's :class takes over from here
                document.documentElement.removeAttribute('data-sidebar');
            },
            sidebarRemembered() {
                try { return localStorage.getItem('ideora.sidebar') !== 'closed'; } catch (e) { return true; }
            },
            toggleSidebar() {
                this.sidebarOpen = ! this.sidebarOpen;
                if (this.isDesktop && ! this.focusMode) {
                    try { localStorage.setItem('ideora.sidebar', this.sidebarOpen ? 'open' : 'closed'); } catch (e) {}
                }
            },
            checkSize() {
                const desktop = window.innerWidth >= 768;
                if (desktop === this.isDesktop) return;
                this.isDesktop = desktop;
                this.sidebarOpen = desktop && ! this.focusMode && this.sidebarRemembered();
            },
            closeMobileSidebar() {
                if (! this.isDesktop || this.focusMode) this.sidebarOpen = false;
            },
            // Once the phone menu or the studio slide-over has slid in: focus the current page (unless the
            // Proyek list holding it is collapsed), else the first menu link
            focusSidebarNav(aside) {
                const current = aside.querySelector('nav [aria-current=page]');
                const target = current && current.offsetParent ? current : aside.querySelector('nav a[href]');
                if (! target) return;
                target.focus({ preventScroll: true });
                target.scrollIntoView({ block: 'nearest' });
            },
            closeTopLayer() {
                if (this.kickMemberModalOpen) { this.kickMemberModalOpen = false; return; }
                if (this.cancelInviteModalOpen) { this.cancelInviteModalOpen = false; this.cancelInviteId = null; return; }
                if (this.deleteWorkspaceModalOpen) { this.deleteWorkspaceModalOpen = false; this.deleteConfirmText = ''; return; }
                if (this.leaveWorkspaceModalOpen) { this.leaveWorkspaceModalOpen = false; return; }
                if (this.settingsModalOpen || this.createWorkspaceModalOpen || this.manageWorkspaceModalOpen || this.helpModalOpen) {
                    this.settingsModalOpen = false;
                    this.createWorkspaceModalOpen = false;
                    this.manageWorkspaceModalOpen = false;
                    this.helpModalOpen = false;
                    return;
                }
                this.closeMobileSidebar();
            }
        }"
        x-init="checkSize()"
        @resize.window="checkSize()"
        @ideora:theme.window="darkMode = $event.detail !== 'light'"
        @keydown.escape.window="closeTopLayer()"
        class="lp-body h-dvh overflow-hidden bg-zinc-950 text-white antialiased"
    >
        {{-- Turns on the lp-reveal styles (motion.js). It sits in <body> on purpose: wire:navigate resets the
             <html> attributes and only re-runs body scripts, so a <head> copy would drop the class after navigating. --}}
        <script>document.documentElement.classList.add('lp-js');</script>

        <a href="#main-content" class="sr-only rounded-lg bg-violet-600 px-3 py-2 text-sm font-medium text-white focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-110 focus:px-3 focus:py-2">Lewati ke konten utama</a>

        <div class="flex h-full w-full overflow-hidden">

            {{-- Mobile backdrop behind the sidebar --}}
            <div
                x-show="sidebarOpen"
                x-transition.opacity
                @click="sidebarOpen = false"
                @class(['fixed inset-0 z-30 bg-black/60 backdrop-blur-sm', 'md:hidden' => ! $focusMode])
                style="display: none;"
                aria-hidden="true"
            ></div>

            {{-- ================= SIDEBAR ================= --}}
            {{-- Hidden off-canvas on phones (also before Alpine boots), a static column from md.
                 In focus mode it is an off-canvas slide-over on every screen size.
                 x-trap starts while the sliding panel is still invisible and cannot focus anything, so x-effect
                 moves focus in (focusSidebarNav) once the 300ms slide-in is done. --}}
            @if ($focusMode)
                <aside
                    id="dashboard-sidebar"
                    aria-label="Navigasi dashboard"
                    class="invisible fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 -translate-x-full flex-col border-r border-white/[0.06] bg-zinc-950 shadow-2xl shadow-black/60 transition-[translate,visibility] duration-300 ease-out"
                    :class="{ 'invisible -translate-x-full': ! sidebarOpen }"
                    x-trap="sidebarOpen"
                    x-effect="if (sidebarOpen) setTimeout(() => { if (sidebarOpen) focusSidebarNav($el) }, 320)"
                >
            @else
                <aside
                    id="dashboard-sidebar"
                    aria-label="Navigasi dashboard"
                    class="fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 flex-col border-r border-white/[0.06] bg-zinc-950 transition-[translate,visibility] duration-300 ease-out max-md:invisible max-md:-translate-x-full max-md:shadow-2xl max-md:shadow-black/60 md:relative md:z-30"
                    :class="{ 'max-md:invisible max-md:-translate-x-full': ! sidebarOpen, 'md:hidden': ! sidebarOpen }"
                    x-trap="sidebarOpen && ! isDesktop"
                    x-effect="if (sidebarOpen && ! isDesktop) setTimeout(() => { if (sidebarOpen && ! isDesktop) focusSidebarNav($el) }, 320)"
                >
            @endif
                {{-- Brand. The logo PNG has transparent padding: the negative margins trim the link box to the visible
                     logo (ml-1 keeps it in place), and overflow-hidden keeps every browser's focus ring on that box. --}}
                <div class="flex h-14 shrink-0 items-center justify-between gap-2 border-b border-white/[0.06] px-4">
                    <a href="/dashboard" wire:navigate class="ml-1 flex items-center overflow-hidden rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-300" aria-label="ideora, ke beranda">
                        <img src="{{ asset('assets/icon-images/ideora.png') }}" class="-my-4 -ml-7 -mr-8 h-[76px] w-auto max-w-none" alt="ideora">
                    </a>
                    <button type="button" @click="sidebarOpen = false" class="inline-flex h-10 w-10 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-white/[0.05] hover:text-white md:hidden" aria-label="Tutup menu">
                        <x-dash.icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                {{-- Workspace switcher --}}
                <div class="relative shrink-0 px-3 pt-3" x-data="{ open: false }" @keydown.escape="if (open) { open = false; $event.stopPropagation(); }">
                    <button
                        type="button"
                        @click="open = ! open"
                        :aria-expanded="open"
                        aria-controls="workspace-menu"
                        class="group flex w-full items-center gap-3 rounded-xl border border-white/[0.08] bg-white/[0.02] p-2 text-left transition hover:border-white/15 hover:bg-white/[0.04]"
                    >
                        <span class="lp-heading-font flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-violet-500/25 bg-linear-to-br from-violet-500/25 to-indigo-500/10 text-sm font-semibold text-violet-100" aria-hidden="true">{{ $initialOf($currentWorkspace->name ?? 'W') }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="sr-only">Workspace aktif:</span>
                            <span class="block truncate text-sm font-medium text-white">{{ $currentWorkspace->name ?? 'Pilih workspace' }}</span>
                            <span class="block truncate text-xs text-zinc-400">{{ $isOwner ? 'Workspace milikmu' : 'Milik ' . $workspaceOwnerName }}</span>
                        </span>
                        <x-dash.icon name="chevron-down" class="h-4 w-4 shrink-0 text-zinc-500 transition-colors group-hover:text-zinc-300" />
                    </button>

                    <div
                        id="workspace-menu"
                        x-show="open"
                        @click.outside="open = false"
                        x-transition:enter="transition duration-150 ease-out"
                        x-transition:enter-start="-translate-y-1 opacity-0"
                        x-transition:enter-end="translate-y-0 opacity-100"
                        x-transition:leave="transition duration-100 ease-in"
                        x-transition:leave-start="opacity-100"
                        x-transition:leave-end="opacity-0"
                        class="absolute inset-x-3 top-full z-50 mt-1.5 rounded-xl border border-white/10 bg-[#100f1b] p-1.5 shadow-2xl shadow-black/60"
                        style="display: none;"
                    >
                        <p class="px-2 pb-1 pt-1.5 text-[11px] font-medium uppercase tracking-wider text-zinc-400">Ganti workspace</p>
                        <div class="custom-scrollbar max-h-60 overflow-y-auto">
                            @foreach ($workspaces as $ws)
                                @php $isCurrentWs = $user->current_workspace_id === $ws->id; @endphp
                                <form action="{{ route('workspaces.switch', $ws->id) }}" method="POST" class="m-0" id="switch-ws-form-{{ $ws->id }}">
                                    @csrf
                                    <button type="{{ $isCurrentWs ? 'button' : 'submit' }}" @if ($isCurrentWs) @click="open = false" aria-current="true" @endif @class([
                                        'flex w-full items-center gap-2.5 rounded-lg px-2 py-2 text-left text-sm transition-colors',
                                        'bg-white/[0.05] font-medium text-white' => $isCurrentWs,
                                        'text-zinc-300 hover:bg-white/[0.05] hover:text-white' => ! $isCurrentWs,
                                    ])>
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md border border-white/10 bg-white/[0.04] text-[11px] font-semibold text-zinc-300" aria-hidden="true">{{ $initialOf($ws->name) }}</span>
                                        <span class="min-w-0 flex-1 truncate">{{ $ws->name }}</span>
                                        @if ($isCurrentWs)
                                            <x-dash.icon name="check" class="h-4 w-4 shrink-0 text-violet-300" />
                                        @endif
                                    </button>
                                </form>
                            @endforeach
                        </div>
                        <div class="my-1.5 h-px bg-white/[0.06]"></div>
                        <button type="button" aria-haspopup="dialog" @click="open = false; createWorkspaceModalOpen = true; closeMobileSidebar()" class="flex w-full items-center gap-2.5 rounded-lg px-2 py-2 text-left text-sm text-zinc-300 transition-colors hover:bg-white/[0.05] hover:text-white">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md border border-dashed border-white/15 text-zinc-400">
                                <x-dash.icon name="plus" class="h-3.5 w-3.5" />
                            </span>
                            Workspace baru
                        </button>
                    </div>
                </div>

                {{-- Navigation --}}
                <nav class="custom-scrollbar mt-2 min-h-0 flex-1 overflow-y-auto px-3 pt-1 pb-4" aria-label="Menu utama">
                    <ul class="flex flex-col gap-0.5">
                        @foreach ($mainLinks as $link)
                            @php $isActive = ! $inProjects && $activeId === $link['id']; @endphp
                            <li>
                                <a href="{{ $link['href'] }}" wire:navigate @if ($isActive) aria-current="page" @endif class="{{ $navItem }} {{ $isActive ? $navItemOn : $navItemOff }}">
                                    @if ($isActive)<span class="{{ $navIndicator }}" aria-hidden="true"></span>@endif
                                    <x-dash.icon :name="$link['icon']" :class="$isActive ? $navIconOn : $navIconOff" />
                                    <span class="min-w-0 flex-1 truncate">{{ $link['label'] }}</span>
                                    @if ($link['badge'] > 0)
                                        <span class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-violet-500/20 px-1.5 text-[11px] font-medium tabular-nums text-violet-200">{{ $link['badge'] > 99 ? '99+' : $link['badge'] }}<span class="sr-only"> pesan belum dibaca</span></span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>

                    <p class="px-2.5 pb-1.5 pt-5 text-[11px] font-medium uppercase tracking-wider text-zinc-400">Workspace</p>
                    <ul class="flex flex-col gap-0.5">
                        {{-- Projects accordion: open on project pages and on /dashboard/new --}}
                        <li x-data="{ open: @js($inProjects) }">
                            <button type="button" @click="open = ! open" :aria-expanded="open" aria-controls="sidebar-projects-panel" class="{{ $navItem }} {{ $inProjects ? 'font-medium text-white hover:bg-white/[0.04]' : $navItemOff }}">
                                <x-dash.icon name="folder" :class="$inProjects ? $navIconOn : $navIconOff" />
                                <span class="min-w-0 flex-1 truncate">Proyek</span>
                                <span class="inline-flex shrink-0 text-zinc-500 transition-transform duration-200" :class="open ? 'rotate-90' : ''" aria-hidden="true">
                                    <x-dash.icon name="chevron-right" class="h-3.5 w-3.5" />
                                </span>
                            </button>
                            <div id="sidebar-projects-panel" x-show="open" x-collapse.duration.200ms @unless ($inProjects) style="display: none;" @endunless>
                                <livewire:sidebar-projects :current-slug="request()->segment(3)" />
                            </div>
                        </li>

                        @foreach ($workspaceLinks as $link)
                            @php $isActive = ! $inProjects && $activeId === $link['id']; @endphp
                            <li>
                                <a href="{{ $link['href'] }}" wire:navigate @if ($isActive) aria-current="page" @endif class="{{ $navItem }} {{ $isActive ? $navItemOn : $navItemOff }}">
                                    @if ($isActive)<span class="{{ $navIndicator }}" aria-hidden="true"></span>@endif
                                    <x-dash.icon :name="$link['icon']" :class="$isActive ? $navIconOn : $navIconOff" />
                                    <span class="min-w-0 flex-1 truncate">{{ $link['label'] }}</span>
                                </a>
                            </li>
                        @endforeach

                        <li>
                            <button type="button" aria-haspopup="dialog" @click="manageWorkspaceModalOpen = true; closeMobileSidebar()" class="{{ $navItem }} {{ $navItemOff }}">
                                <x-dash.icon name="users" :class="$navIconOff" />
                                <span class="min-w-0 flex-1 truncate">Kelola workspace</span>
                            </button>
                        </li>
                    </ul>
                </nav>

                {{-- Settings + account --}}
                <div class="shrink-0 border-t border-white/[0.06] p-3">
                    @if ($user->isAdmin())
                        <a href="{{ route('admin.overview') }}" class="{{ $navItem }} mb-1.5 border border-violet-500/25 bg-violet-500/10 text-violet-200 transition hover:border-violet-500/40 hover:bg-violet-500/20 hover:text-white">
                            <x-dash.icon name="shield" class="h-[18px] w-[18px] shrink-0 text-violet-400" />
                            <span class="min-w-0 flex-1 truncate font-medium">Panel Admin</span>
                            <x-dash.badge variant="violet">Admin</x-dash.badge>
                        </a>
                    @endif

                    {{-- The project studio has no top bar, so its help button is here --}}
                    @if ($focusMode)
                        <button type="button" aria-haspopup="dialog" @click="helpModalOpen = true; activeHelpTab = 'guide'; closeMobileSidebar()" class="{{ $navItem }} {{ $navItemOff }}">
                            <x-dash.icon name="help" :class="$navIconOff" />
                            <span class="min-w-0 flex-1 truncate">Bantuan</span>
                        </button>
                    @endif

                    <button type="button" aria-haspopup="dialog" @click="settingsModalOpen = true; closeMobileSidebar()" class="{{ $navItem }} {{ $navItemOff }}">
                        <x-dash.icon name="settings" :class="$navIconOff" />
                        <span class="min-w-0 flex-1 truncate">Pengaturan</span>
                    </button>

                    <div class="mt-2 flex items-center gap-3 rounded-xl border border-white/[0.06] bg-white/[0.02] p-2.5">
                        @if ($user->avatar)
                            <img src="{{ $user->avatar }}" class="{{ $avatar }} object-cover" alt="" referrerpolicy="no-referrer">
                        @else
                            <span class="{{ $avatar }} flex items-center justify-center bg-white/[0.04] text-xs font-semibold text-zinc-200" aria-hidden="true">{{ $initialOf($user->name) }}</span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-white">{{ $user->name }}</p>
                            <p class="truncate text-xs text-zinc-400">{{ $user->email }}</p>
                        </div>
                        <button type="submit" form="logout-form" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-red-500/10 hover:text-red-300 md:h-8 md:w-8" aria-label="Keluar dari akun" title="Keluar">
                            <x-dash.icon name="logout" class="h-4 w-4" />
                        </button>
                    </div>
                    <form id="logout-form" action="{{ route('logout') }}" method="POST" class="hidden">
                        @csrf
                    </form>
                </div>
            </aside>

            {{-- ================= MAIN COLUMN ================= --}}
            <div class="flex min-w-0 flex-1 flex-col">
                @unless ($user->hasVerifiedEmail())
                    {{-- Email sign-ups: verifying unlocks the welcome tokens and workspace invites --}}
                    <div x-data="{ open: true }" x-show="open" role="status" class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-b border-amber-500/20 bg-amber-500/[0.07] px-4 py-2.5 sm:px-5">
                        <x-dash.icon name="mail" class="h-4 w-4 shrink-0 text-amber-300" />
                        <p class="min-w-0 flex-1 text-sm leading-relaxed text-amber-100">
                            Verifikasi email <strong class="break-all font-medium text-white">{{ $user->email }}</strong> untuk dapat 20 token gratis dan bisa berkolaborasi di workspace.
                        </p>
                        <div class="flex shrink-0 items-center gap-2">
                            @if (app()->isLocal() && config('mail.default') === 'log')
                                {{-- Local development only: emails go to storage/logs, so the link is offered here --}}
                                <a href="{{ URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())]) }}" class="text-xs font-medium text-amber-300 underline underline-offset-2 transition hover:text-amber-200">Verifikasi sekarang (mode lokal)</a>
                            @endif
                            <form method="POST" action="{{ route('verification.send') }}" x-data="{ busy: false }" @submit="busy = true" class="m-0">
                                @csrf
                                <button type="submit" :disabled="busy" class="inline-flex h-8 items-center rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 text-xs font-medium text-amber-100 transition hover:bg-amber-500/20 disabled:opacity-60">Kirim ulang link</button>
                            </form>
                            <button type="button" @click="open = false" aria-label="Tutup pengingat verifikasi" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-amber-200/70 transition hover:bg-amber-500/10 hover:text-amber-100">
                                <x-dash.icon name="x" class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                @endunless

                @unless ($focusMode)
                <header class="flex h-14 shrink-0 items-center gap-2 border-b border-white/[0.06] px-3 sm:gap-3 sm:px-5">
                    <button
                        type="button"
                        @click="toggleSidebar()"
                        aria-controls="dashboard-sidebar"
                        :aria-expanded="sidebarOpen"
                        aria-label="Tampilkan menu samping"
                        :aria-label="sidebarOpen ? 'Sembunyikan menu samping' : 'Tampilkan menu samping'"
                        class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-white/[0.05] hover:text-white md:h-9 md:w-9"
                    >
                        <svg class="h-5 w-5 md:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/></svg>
                        <x-dash.icon name="sidebar" class="hidden h-[18px] w-[18px] md:block" />
                    </button>
                    <span @class(['hidden h-5 w-px bg-white/10 sm:block', 'md:hidden' => ! $inProjects]) aria-hidden="true"></span>

                    {{-- From md the sidebar and the page's own H1 already name a top-level page, so its title stays
                         for screen readers only there. Project pages keep the visible "Proyek ›" trail. --}}
                    <nav aria-label="Breadcrumb" class="min-w-0 flex-1">
                        <ol class="flex min-w-0 items-center gap-1.5 text-sm">
                            @if ($inProjects)
                                <li class="shrink-0 text-zinc-400">Proyek</li>
                                <li class="shrink-0 text-zinc-600" aria-hidden="true"><x-dash.icon name="chevron-right" class="h-3.5 w-3.5" /></li>
                            @endif
                            <li @class(['min-w-0 truncate font-medium text-white', 'md:sr-only' => ! $inProjects]) aria-current="page">@yield('page_title', 'Dashboard')</li>
                        </ol>
                    </nav>

                    <x-theme-toggle class="md:h-9 md:w-9" />

                    <button type="button" aria-haspopup="dialog" @click="helpModalOpen = true; activeHelpTab = 'guide'" class="inline-flex h-10 min-w-10 shrink-0 items-center justify-center gap-2 rounded-lg px-2.5 text-sm text-zinc-400 transition hover:bg-white/[0.05] hover:text-white md:h-9">
                        <x-dash.icon name="help" class="h-[18px] w-[18px]" />
                        <span class="sr-only sm:not-sr-only">Bantuan</span>
                    </button>
                </header>
                @endunless

                {{-- Pages render here (they wrap themselves in .lp-body max-w-6xl). Full-height pages such as the
                     project studio replace the padding with @section('main_class') --}}
                <main id="main-content" tabindex="-1" class="custom-scrollbar min-h-0 flex-1 overflow-x-hidden @yield('main_class', 'overflow-y-auto px-4 py-6 sm:px-6 md:px-8 md:py-8')">
                    @yield('content')
                </main>
            </div>
        </div>

        {{-- ================= SETTINGS MODAL ================= --}}
        <div x-show="settingsModalOpen" x-transition.opacity.duration.200ms class="{{ $modalOverlay }}" style="display: none;">
            <div class="absolute inset-0" @click="settingsModalOpen = false" aria-hidden="true"></div>
            <div
                x-show="settingsModalOpen"
                x-transition
                x-trap="settingsModalOpen"
                x-data="{ saving: false }"
                @pageshow.window="saving = false"
                role="dialog"
                aria-modal="true"
                aria-labelledby="settings-modal-title"
                class="{{ $modalPanel }} max-w-xl sm:h-[36rem]"
            >
                <div class="{{ $modalHead }}">
                    <div class="min-w-0">
                        <h2 id="settings-modal-title" class="{{ $modalTitle }}">Pengaturan</h2>
                        <p class="mt-1 text-sm text-zinc-400">Atur profil, mesin AI, dan cara masuk ke akunmu.</p>
                    </div>
                    <button type="button" @click="settingsModalOpen = false" class="{{ $closeBtn }}" aria-label="Tutup pengaturan">
                        <x-dash.icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <div class="shrink-0 px-5 pt-4 sm:px-6">
                    <div role="tablist" aria-label="Bagian pengaturan" class="{{ $tabList }} grid-cols-3">
                        <button type="button" role="tab" id="settings-tab-general" aria-controls="settings-panel-general" :aria-selected="activeSettingsTab === 'general'" @click="activeSettingsTab = 'general'" class="{{ $tabBtn }}" :class="activeSettingsTab === 'general' ? @js($tabOn) : @js($tabOff)">
                            <x-dash.icon name="user" class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Profil</span>
                        </button>
                        <button type="button" role="tab" id="settings-tab-api" aria-controls="settings-panel-api" :aria-selected="activeSettingsTab === 'api'" @click="activeSettingsTab = 'api'" class="{{ $tabBtn }}" :class="activeSettingsTab === 'api' ? @js($tabOn) : @js($tabOff)">
                            <x-dash.icon name="bot" class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Mesin AI</span>
                        </button>
                        <button type="button" role="tab" id="settings-tab-account" aria-controls="settings-panel-account" :aria-selected="activeSettingsTab === 'account'" @click="activeSettingsTab = 'account'" class="{{ $tabBtn }}" :class="activeSettingsTab === 'account' ? @js($tabOn) : @js($tabOff)">
                            <x-dash.icon name="lock" class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Akun</span>
                        </button>
                    </div>
                </div>

                <div class="{{ $modalBody }}">
                    {{-- Tab: Profil --}}
                    <div id="settings-panel-general" role="tabpanel" aria-labelledby="settings-tab-general" x-show="activeSettingsTab === 'general'" class="space-y-5">
                        {{-- No m-0 on forms inside space-y-*: it would override the (zero-specificity) gap --}}
                        <form id="profile-update-form" action="{{ route('profile.update') }}" method="POST" @submit="saving = true">
                            @csrf
                            @method('PUT')
                            <label for="settings-name" class="{{ $label }}">Nama</label>
                            <input
                                id="settings-name"
                                type="text"
                                name="name"
                                value="{{ $user->name }}"
                                required
                                maxlength="255"
                                autocomplete="name"
                                placeholder="Nama kamu"
                                aria-describedby="settings-name-help"
                                class="{{ $input }}"
                            />
                            <p id="settings-name-help" class="mt-1.5 text-xs text-zinc-400">Nama ini terlihat oleh anggota lain di workspace-mu.</p>
                        </form>

                        {{-- Language and theme have no effect yet: shown honestly as "Segera hadir" --}}
                        <section aria-labelledby="settings-appearance-title" class="{{ $listBox }}">
                            <div class="flex items-start justify-between gap-3 px-4 py-3">
                                <div class="min-w-0">
                                    <h3 id="settings-appearance-title" class="{{ $sectionTitle }}">Tampilan</h3>
                                    <p class="{{ $sectionDesc }}">Pilih tema gelap atau terang. Bahasa lain segera hadir.</p>
                                </div>
                            </div>
                            <div class="flex items-center justify-between gap-3 px-4 py-3">
                                <label for="settings-language" class="text-sm text-zinc-300">Bahasa</label>
                                <select id="settings-language" disabled class="w-40 cursor-not-allowed rounded-lg border border-white/10 bg-white/[0.03] px-2.5 py-1.5 text-sm text-zinc-400 opacity-70">
                                    <option value="id" selected>Bahasa Indonesia</option>
                                    <option value="en">English (US)</option>
                                </select>
                            </div>
                            <div class="flex items-center justify-between gap-3 px-4 py-3">
                                <span id="settings-theme-label" class="text-sm text-zinc-300">Tema gelap</span>
                                <button
                                    type="button"
                                    role="switch"
                                    onclick="window.ideoraToggleTheme()"
                                    :aria-checked="darkMode"
                                    aria-labelledby="settings-theme-label"
                                    class="inline-flex h-5 w-9 shrink-0 items-center rounded-full border p-0.5 transition-colors"
                                    :class="darkMode ? 'border-violet-500/40 bg-violet-500/30' : 'border-white/10 bg-white/20'"
                                >
                                    <span class="h-3.5 w-3.5 rounded-full bg-white transition-transform" :class="darkMode ? 'translate-x-4' : 'translate-x-0'"></span>
                                </button>
                            </div>
                        </section>
                    </div>

                    {{-- Tab: Mesin AI --}}
                    <div id="settings-panel-api" role="tabpanel" aria-labelledby="settings-tab-api" x-show="activeSettingsTab === 'api'" class="space-y-6" style="display: none;">
                        <section aria-labelledby="settings-ai-title">
                            <h3 id="settings-ai-title" class="{{ $sectionTitle }}">Mesin AI</h3>
                            <p class="{{ $sectionDesc }}">Dipakai untuk menyusun PRD, tech stack, skema database, dan roadmap proyekmu.</p>

                            <div class="mt-3 space-y-3">
                                <div class="flex items-start gap-3 rounded-xl border border-white/10 bg-white/[0.02] p-4">
                                    <span class="{{ $iconTile }} border-violet-500/25 bg-violet-500/10 text-violet-200"><x-dash.icon name="sparkles" class="h-4 w-4" /></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <p class="text-sm font-medium text-white">ideora AI</p>
                                            <x-dash.badge variant="emerald" dot>Aktif</x-dash.badge>
                                        </div>
                                        <p class="mt-1 text-xs leading-relaxed text-zinc-400">Mesin bawaan untuk semua proyek. Setiap proses AI memakai token dari workspace yang sedang aktif.</p>
                                    </div>
                                </div>

                                {{-- Custom API keys are not built yet: an honest "Segera hadir" note, without mock controls --}}
                                <div class="rounded-xl border border-dashed border-white/10 p-4">
                                    <div class="flex items-start gap-3">
                                        <span class="{{ $iconTile }} border-white/10 bg-white/[0.04] text-zinc-400"><x-dash.icon name="key" class="h-4 w-4" /></span>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <p class="text-sm font-medium text-white">Pakai API key sendiri</p>
                                                <x-dash.badge variant="violet">Segera hadir</x-dash.badge>
                                            </div>
                                            <p class="mt-1 text-xs leading-relaxed text-zinc-400">Nanti kamu bisa memakai API key Gemini, OpenAI, atau 9router milikmu sendiri. Selama fitur ini belum aktif, semua proses tetap lewat ideora AI dan memakai token workspace.</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    {{-- Tab: Akun (how the user signs in) --}}
                    @php
                        $hasPassword = filled($user->password);
                        $passwordErrors = $errors->getBag('password');
                        $isVerified = $user->hasVerifiedEmail();
                    @endphp
                    <div id="settings-panel-account" role="tabpanel" aria-labelledby="settings-tab-account" x-show="activeSettingsTab === 'account'" class="space-y-6" style="display: none;">
                        @if (session('password_cleared'))
                            {{-- Shown after Google claimed an account whose email was never verified --}}
                            <div role="status" class="flex items-start gap-3 rounded-xl border border-amber-500/25 bg-amber-500/10 p-4 text-sm leading-relaxed text-amber-100">
                                <x-dash.icon name="alert" class="mt-0.5 h-4 w-4 shrink-0 text-amber-300" />
                                <p>Kata sandi lama akun ini dihapus, karena emailnya belum pernah diverifikasi sebelum kamu masuk dengan Google. Buat kata sandi baru di bawah kalau kamu juga ingin masuk dengan email.</p>
                            </div>
                        @endif

                        <section aria-labelledby="settings-signin-title">
                            <h3 id="settings-signin-title" class="{{ $sectionTitle }}">Cara masuk</h3>
                            <p class="{{ $sectionDesc }}">Kamu bisa masuk dengan Google, atau dengan email dan kata sandi.</p>

                            <ul class="{{ $listBox }} mt-3">
                                <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 px-4 py-3">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <span class="{{ $iconTile }} border-white/10 bg-white/[0.04]">
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true">
                                                <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
                                                <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
                                                <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" fill="#FBBC05"/>
                                                <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
                                            </svg>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="text-sm font-medium text-white">Google</p>
                                            <p class="truncate text-xs text-zinc-400">{{ $user->google_id ? 'Sudah terhubung ke akunmu' : 'Belum terhubung' }}</p>
                                        </div>
                                    </div>
                                    @if ($user->google_id)
                                        <x-dash.badge variant="emerald" dot class="shrink-0">Terhubung</x-dash.badge>
                                    @else
                                        <x-dash.button size="sm" href="/auth/google/redirect">Hubungkan</x-dash.button>
                                    @endif
                                </li>
                                <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 px-4 py-3">
                                    <div class="flex min-w-0 flex-1 items-center gap-3">
                                        <span class="{{ $iconTile }} border-white/10 bg-white/[0.04] text-zinc-300">
                                            <x-dash.icon name="mail" class="h-4 w-4" />
                                        </span>
                                        <div class="min-w-0">
                                            <p class="text-sm font-medium text-white">Email</p>
                                            <p class="truncate text-xs text-zinc-400">{{ $user->email }}</p>
                                        </div>
                                    </div>
                                    @if ($isVerified)
                                        <x-dash.badge variant="emerald" dot class="shrink-0">Terverifikasi</x-dash.badge>
                                    @else
                                        <form method="POST" action="{{ route('verification.send') }}" class="shrink-0" x-data="{ busy: false }" @submit="busy = true">
                                            @csrf
                                            <x-dash.button type="submit" size="sm" x-bind:disabled="busy">Kirim link verifikasi</x-dash.button>
                                        </form>
                                    @endif
                                </li>
                            </ul>
                        </section>

                        <section aria-labelledby="settings-password-title">
                            <h3 id="settings-password-title" class="{{ $sectionTitle }}">{{ $hasPassword ? 'Ubah kata sandi' : 'Buat kata sandi' }}</h3>
                            <p class="{{ $sectionDesc }}">
                                @if ($hasPassword)
                                    Kata sandi dipakai saat kamu masuk dengan email. Setelah diubah, perangkat lain yang masih masuk akan dikeluarkan.
                                @elseif ($user->google_id)
                                    Akunmu masuk lewat Google. Buat kata sandi supaya kamu juga bisa masuk dengan email.
                                @else
                                    Akunmu belum punya kata sandi. Masuk dengan GitHub sudah tidak tersedia, jadi buat kata sandi (atau hubungkan Google) supaya kamu tetap bisa masuk.
                                @endif
                            </p>

                            <form action="{{ route('profile.password') }}" method="POST" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false" class="mt-3 space-y-3 rounded-xl border border-white/10 bg-white/[0.02] p-4">
                                @csrf
                                @method('PUT')
                                {{-- Lets password managers save the new password for the right account --}}
                                <input type="email" value="{{ $user->email }}" autocomplete="username" readonly hidden>

                                @if ($hasPassword)
                                    <div>
                                        <label for="settings-current-password" class="{{ $label }}">Kata sandi saat ini</label>
                                        <input id="settings-current-password" type="password" name="current_password" required autocomplete="current-password" maxlength="255" @if ($passwordErrors->has('current_password')) aria-invalid="true" aria-describedby="settings-current-password-error" autofocus @endif class="{{ $input }}">
                                        @error('current_password', 'password')
                                            <p id="settings-current-password-error" class="mt-1 text-xs text-red-400">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endif
                                <div>
                                    <label for="settings-new-password" class="{{ $label }}">Kata sandi baru</label>
                                    <input id="settings-new-password" type="password" name="password" required minlength="8" maxlength="255" autocomplete="new-password" aria-describedby="settings-new-password-help{{ $passwordErrors->has('password') ? ' settings-new-password-error' : '' }}" @if ($passwordErrors->has('password')) aria-invalid="true" @endif @if ($passwordErrors->has('password') && ! $passwordErrors->has('current_password')) autofocus @endif class="{{ $input }}">
                                    <p id="settings-new-password-help" class="mt-1 text-xs text-zinc-400">Minimal 8 karakter.</p>
                                    @error('password', 'password')
                                        <p id="settings-new-password-error" class="mt-1 text-xs text-red-400">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label for="settings-confirm-password" class="{{ $label }}">Ulangi kata sandi baru</label>
                                    <input id="settings-confirm-password" type="password" name="password_confirmation" required maxlength="255" autocomplete="new-password" class="{{ $input }}">
                                </div>
                                <div class="flex justify-end pt-1">
                                    <x-dash.button type="submit" variant="primary" size="sm" icon="lock" x-bind:disabled="busy">
                                        <span x-text="busy ? 'Menyimpan…' : @js($hasPassword ? 'Simpan kata sandi' : 'Buat kata sandi')">{{ $hasPassword ? 'Simpan kata sandi' : 'Buat kata sandi' }}</span>
                                    </x-dash.button>
                                </div>
                            </form>
                        </section>
                    </div>
                </div>

                <div class="{{ $modalFoot }}">
                    <x-dash.button variant="secondary" x-on:click="settingsModalOpen = false">
                        <span x-text="activeSettingsTab === 'general' ? 'Batal' : 'Tutup'">Batal</span>
                    </x-dash.button>
                    <x-dash.button type="submit" form="profile-update-form" variant="primary" x-show="activeSettingsTab === 'general'" x-bind:disabled="saving">
                        <span x-text="saving ? 'Menyimpan…' : 'Simpan'">Simpan</span>
                    </x-dash.button>
                </div>
            </div>
        </div>

        {{-- ================= CREATE WORKSPACE MODAL ================= --}}
        <div x-show="createWorkspaceModalOpen" x-transition.opacity.duration.200ms class="{{ $modalOverlay }}" style="display: none;">
            <div class="absolute inset-0" @click="createWorkspaceModalOpen = false" aria-hidden="true"></div>
            <div x-show="createWorkspaceModalOpen" x-transition x-trap="createWorkspaceModalOpen" role="dialog" aria-modal="true" aria-labelledby="create-workspace-title" class="{{ $modalPanel }} max-w-md">
                <form action="{{ route('workspaces.create') }}" method="POST" class="m-0 flex min-h-0 flex-1 flex-col" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
                    @csrf
                    <div class="{{ $modalHead }}">
                        <div class="min-w-0">
                            <h2 id="create-workspace-title" class="{{ $modalTitle }}">Workspace baru</h2>
                            <p class="mt-1 text-sm text-zinc-400">Pisahkan proyek dan kolaborasi tim di workspace sendiri.</p>
                        </div>
                        <button type="button" @click="createWorkspaceModalOpen = false" class="{{ $closeBtn }}" aria-label="Tutup">
                            <x-dash.icon name="x" class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="{{ $modalBody }}">
                        <label for="create-workspace-name" class="{{ $label }}">Nama workspace</label>
                        <input
                            id="create-workspace-name"
                            type="text"
                            name="name"
                            required
                            maxlength="255"
                            autocomplete="off"
                            autofocus
                            placeholder="Misalnya: Tim Produk"
                            aria-describedby="create-workspace-help"
                            class="{{ $input }}"
                        />
                        <p id="create-workspace-help" class="mt-1.5 text-xs leading-relaxed text-zinc-400">Saldo token workspace baru mulai dari 0. Setelah dibuat, kamu langsung pindah ke workspace ini.</p>
                    </div>

                    <div class="{{ $modalFoot }}">
                        <x-dash.button variant="secondary" x-on:click="createWorkspaceModalOpen = false">Batal</x-dash.button>
                        <x-dash.button type="submit" variant="primary" x-bind:disabled="busy">Buat workspace</x-dash.button>
                    </div>
                </form>
            </div>
        </div>

        {{-- ================= MANAGE WORKSPACE MODAL ================= --}}
        {{-- Tabs: Token, Anggota (members + invite + pending invites), Pengaturan (rename + delete / leave).
             The older activeManageTab values ('invite', 'rename', 'danger', 'leave') still open the right tab. --}}
        <div x-show="manageWorkspaceModalOpen" x-transition.opacity.duration.200ms class="{{ $modalOverlay }}" style="display: none;">
            <div class="absolute inset-0" @click="manageWorkspaceModalOpen = false" aria-hidden="true"></div>
            <div x-show="manageWorkspaceModalOpen" x-transition x-trap="manageWorkspaceModalOpen" role="dialog" aria-modal="true" aria-labelledby="manage-workspace-title" class="{{ $modalPanel }} max-w-xl sm:h-[36rem]">
                <div class="{{ $modalHead }}">
                    <div class="min-w-0">
                        <h2 id="manage-workspace-title" class="{{ $modalTitle }}">Kelola workspace</h2>
                        <div class="mt-1 flex min-w-0 items-center gap-2">
                            <p class="truncate text-sm text-zinc-400">{{ $currentWorkspace->name ?? 'Workspace' }}</p>
                            <x-dash.badge :variant="$isOwner ? 'violet' : 'neutral'" class="shrink-0">{{ $isOwner ? 'Pemilik' : 'Anggota' }}</x-dash.badge>
                        </div>
                    </div>
                    <button type="button" @click="manageWorkspaceModalOpen = false" class="{{ $closeBtn }}" aria-label="Tutup kelola workspace">
                        <x-dash.icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <div class="shrink-0 px-5 pt-4 sm:px-6">
                    <div role="tablist" aria-label="Bagian kelola workspace" class="{{ $tabList }} grid-cols-3">
                        <button type="button" role="tab" id="manage-tab-tokens" aria-controls="manage-panel-tokens" :aria-selected="activeManageTab === 'tokens'" @click="activeManageTab = 'tokens'" class="{{ $tabBtn }}" :class="activeManageTab === 'tokens' ? @js($tabOn) : @js($tabOff)">
                            <x-dash.icon name="gem" class="hidden h-3.5 w-3.5 shrink-0 sm:block" />
                            <span class="truncate">Token</span>
                        </button>
                        <button type="button" role="tab" id="manage-tab-members" aria-controls="manage-panel-members" :aria-selected="['members', 'invite'].includes(activeManageTab)" @click="activeManageTab = 'members'" class="{{ $tabBtn }}" :class="['members', 'invite'].includes(activeManageTab) ? @js($tabOn) : @js($tabOff)">
                            <x-dash.icon name="users" class="hidden h-3.5 w-3.5 shrink-0 sm:block" />
                            <span class="truncate">Anggota</span>
                            <span class="tabular-nums text-zinc-400">{{ $members->count() }}</span>
                        </button>
                        <button type="button" role="tab" id="manage-tab-settings" aria-controls="manage-panel-settings" :aria-selected="['rename', 'danger', 'leave'].includes(activeManageTab)" @click="activeManageTab = @js($isOwner ? 'rename' : 'leave')" class="{{ $tabBtn }}" :class="['rename', 'danger', 'leave'].includes(activeManageTab) ? @js($tabOn) : @js($tabOff)">
                            <x-dash.icon name="settings" class="hidden h-3.5 w-3.5 shrink-0 sm:block" />
                            <span class="truncate">Pengaturan</span>
                        </button>
                    </div>
                </div>

                <div class="{{ $modalBody }}">
                    {{-- Tab: Token --}}
                    <div id="manage-panel-tokens" role="tabpanel" aria-labelledby="manage-tab-tokens" x-show="activeManageTab === 'tokens'" class="space-y-5">
                        <div class="flex flex-wrap items-center gap-4 rounded-xl border border-white/10 bg-white/[0.02] p-4">
                            <img src="{{ asset('assets/icon-images/emerald-icon.png') }}" class="h-10 w-10 shrink-0 object-contain" alt="">
                            <div class="min-w-40 flex-1">
                                <p class="text-xs text-zinc-400">Saldo token</p>
                                <p class="flex flex-wrap items-baseline gap-x-1.5">
                                    <span class="lp-heading-font text-2xl font-semibold tabular-nums text-white">{{ number_format($tokenBalance, 0, ',', '.') }}</span>
                                    <span class="text-sm text-zinc-400">token</span>
                                </p>
                                <p class="mt-0.5 text-xs text-zinc-400">Dipakai bersama oleh semua anggota.</p>
                            </div>
                            <x-dash.button variant="primary" size="sm" icon="plus" href="/dashboard/pricing" wire:navigate>Beli token</x-dash.button>
                        </div>

                        <section aria-labelledby="manage-costs-title">
                            <h3 id="manage-costs-title" class="{{ $sectionTitle }}">Biaya pemakaian</h3>
                            <ul class="{{ $listBox }} mt-2">
                                <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                    <span class="text-zinc-300">Generate proyek baru</span>
                                    <span class="shrink-0 font-medium text-white">10 token</span>
                                </li>
                                <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                    <span class="text-zinc-300">Ubah proyek dengan AI</span>
                                    <span class="shrink-0 font-medium text-white">{{ $editCost }} token</span>
                                </li>
                                <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                    <span class="text-zinc-300">Ekspor &amp; salin konteks</span>
                                    <span class="shrink-0 font-medium text-emerald-300">Gratis</span>
                                </li>
                            </ul>
                        </section>
                    </div>

                    {{-- Tab: Anggota --}}
                    <div id="manage-panel-members" role="tabpanel" aria-labelledby="manage-tab-members" x-show="['members', 'invite'].includes(activeManageTab)" class="space-y-6" style="display: none;">
                        @if ($isOwner)
                            <form action="{{ route('workspaces.invite') }}" method="POST" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
                                @csrf
                                <label for="invite-email" class="{{ $label }}">Undang anggota lewat email</label>
                                <div class="flex flex-col gap-2 sm:flex-row">
                                    <input
                                        id="invite-email"
                                        type="email"
                                        name="email"
                                        required
                                        maxlength="255"
                                        autocomplete="off"
                                        placeholder="nama@email.com"
                                        aria-describedby="invite-email-help"
                                        class="{{ $input }} h-10 sm:flex-1"
                                    />
                                    <x-dash.button type="submit" variant="primary" icon="send" x-bind:disabled="busy">Kirim undangan</x-dash.button>
                                </div>
                                <p id="invite-email-help" class="mt-1.5 text-xs leading-relaxed text-zinc-400">Undangan masuk ke Inbox mereka. Pastikan email itu sudah terdaftar di ideora.</p>
                            </form>
                        @endif

                        <section aria-labelledby="manage-members-title">
                            <div class="mb-2 flex items-center justify-between gap-3">
                                <h3 id="manage-members-title" class="{{ $sectionTitle }}">Anggota aktif</h3>
                                <span class="text-xs text-zinc-400">{{ $members->count() }} orang</span>
                            </div>
                            @if ($members->isEmpty())
                                <p class="rounded-xl border border-dashed border-white/10 px-4 py-6 text-center text-xs text-zinc-400">Belum ada anggota di workspace ini.</p>
                            @else
                                <ul class="{{ $listBox }}">
                                    @foreach ($members as $member)
                                        <li class="flex items-center gap-3 px-3 py-2.5 sm:px-4">
                                            @if ($member->avatar)
                                                <img src="{{ $member->avatar }}" class="{{ $avatar }} object-cover" alt="" referrerpolicy="no-referrer">
                                            @else
                                                <span class="{{ $avatar }} flex items-center justify-center bg-white/[0.04] text-xs font-semibold text-zinc-200" aria-hidden="true">{{ $initialOf($member->name) }}</span>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <div class="flex min-w-0 items-center gap-2">
                                                    <p class="truncate text-sm font-medium text-white">{{ $member->name }}@if ($member->id === auth()->id()) <span class="font-normal text-zinc-400">(kamu)</span>@endif</p>
                                                    <x-dash.badge :variant="$member->pivot->role === 'owner' ? 'violet' : 'neutral'" class="shrink-0">{{ $roleLabel($member->pivot->role) }}</x-dash.badge>
                                                </div>
                                                <p class="truncate text-xs text-zinc-400">{{ $member->email }}</p>
                                            </div>
                                            @if ($isOwner && $member->id !== auth()->id())
                                                <button
                                                    type="button"
                                                    @click="kickMemberUrl = @js(route('workspaces.kick', $member->id)); kickMemberName = @js($member->name); kickMemberModalOpen = true"
                                                    class="{{ $rowDangerBtn }}"
                                                    aria-label="Keluarkan {{ $member->name }}"
                                                >
                                                    <x-dash.icon name="x" class="h-3.5 w-3.5 sm:hidden" />
                                                    <span class="hidden sm:inline">Keluarkan</span>
                                                </button>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            @unless ($isOwner)
                                <p class="mt-2 text-xs text-zinc-400">Hanya pemilik workspace yang bisa mengundang atau mengeluarkan anggota.</p>
                            @endunless
                        </section>

                        @if ($isOwner)
                            <section aria-labelledby="manage-invites-title">
                                <div class="mb-2 flex items-center justify-between gap-3">
                                    <h3 id="manage-invites-title" class="{{ $sectionTitle }}">Undangan tertunda</h3>
                                    <span class="text-xs text-zinc-400">{{ $pendingInvites->count() }} undangan</span>
                                </div>
                                @if ($pendingInvites->isEmpty())
                                    <p class="rounded-xl border border-dashed border-white/10 px-4 py-6 text-center text-xs text-zinc-400">Belum ada undangan yang menunggu jawaban.</p>
                                @else
                                    <ul class="{{ $listBox }}">
                                        @foreach ($pendingInvites as $invite)
                                            @php
                                                $inviteName = $invite->user?->name ?? 'Pengguna';
                                                $inviteEmail = $invite->user?->email ?? '';
                                                $inviteAvatar = $invite->user?->avatar;
                                            @endphp
                                            <li class="flex items-center gap-3 px-3 py-2.5 sm:px-4">
                                                @if ($inviteAvatar)
                                                    <img src="{{ $inviteAvatar }}" class="{{ $avatar }} object-cover" alt="" referrerpolicy="no-referrer">
                                                @else
                                                    <span class="{{ $avatar }} flex items-center justify-center bg-white/[0.04] text-xs font-semibold text-zinc-200" aria-hidden="true">{{ $initialOf($inviteName) }}</span>
                                                @endif
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex min-w-0 items-center gap-2">
                                                        <p class="truncate text-sm font-medium text-white">{{ $inviteName }}</p>
                                                        <x-dash.badge variant="amber" class="shrink-0">Menunggu</x-dash.badge>
                                                    </div>
                                                    <p class="truncate text-xs text-zinc-400">{{ $inviteEmail }}</p>
                                                </div>
                                                <button
                                                    type="button"
                                                    @click="cancelInviteId = @js($invite->id); cancelInviteName = @js($inviteName); cancelInviteModalOpen = true"
                                                    class="{{ $rowDangerBtn }}"
                                                    aria-label="Batalkan undangan untuk {{ $inviteName }}"
                                                >
                                                    <x-dash.icon name="x" class="h-3.5 w-3.5 sm:hidden" />
                                                    <span class="hidden sm:inline">Batalkan</span>
                                                </button>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </section>
                        @endif
                    </div>

                    {{-- Tab: Pengaturan --}}
                    <div id="manage-panel-settings" role="tabpanel" aria-labelledby="manage-tab-settings" x-show="['rename', 'danger', 'leave'].includes(activeManageTab)" class="space-y-6" style="display: none;">
                        @if ($isOwner)
                            <form action="{{ route('workspaces.rename') }}" method="POST" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
                                @csrf
                                <label for="rename-workspace-name" class="{{ $label }}">Nama workspace</label>
                                <div class="flex flex-col gap-2 sm:flex-row">
                                    <input
                                        id="rename-workspace-name"
                                        type="text"
                                        name="name"
                                        required
                                        maxlength="255"
                                        value="{{ $currentWorkspace->name ?? '' }}"
                                        autocomplete="off"
                                        class="{{ $input }} h-10 sm:flex-1"
                                    />
                                    <x-dash.button type="submit" variant="primary" x-bind:disabled="busy">Simpan nama</x-dash.button>
                                </div>
                            </form>

                            <section aria-labelledby="manage-delete-title" class="rounded-xl border border-red-500/20 bg-red-500/[0.04] p-4">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="min-w-0">
                                        <h3 id="manage-delete-title" class="text-sm font-medium text-red-200">Hapus workspace</h3>
                                        <p class="mt-1 text-xs leading-relaxed text-zinc-400">Semua proyek, skema database, tech stack, riwayat transaksi, dan saldo token di workspace ini ikut terhapus permanen.</p>
                                    </div>
                                    <x-dash.button variant="danger" icon="trash" x-on:click="deleteConfirmText = ''; deleteWorkspaceModalOpen = true">Hapus</x-dash.button>
                                </div>
                            </section>
                        @else
                            <p class="text-sm leading-relaxed text-zinc-400">Kamu bergabung sebagai anggota. Hanya pemiliknya, {{ $workspaceOwnerName }}, yang bisa mengubah nama atau menghapus workspace ini.</p>

                            <section aria-labelledby="manage-leave-title" class="rounded-xl border border-red-500/20 bg-red-500/[0.04] p-4">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="min-w-0">
                                        <h3 id="manage-leave-title" class="text-sm font-medium text-red-200">Keluar dari workspace</h3>
                                        <p class="mt-1 text-xs leading-relaxed text-zinc-400">Kamu akan kehilangan akses ke semua proyek di workspace ini.</p>
                                    </div>
                                    <x-dash.button variant="danger" icon="logout" x-on:click="leaveWorkspaceModalOpen = true">Keluar</x-dash.button>
                                </div>
                            </section>
                        @endif
                    </div>
                </div>

                <div class="{{ $modalFoot }}">
                    <x-dash.button variant="secondary" x-on:click="manageWorkspaceModalOpen = false">Tutup</x-dash.button>
                </div>
            </div>
        </div>

        {{-- ================= HELP MODAL ================= --}}
        {{-- A short guide, and a form to the team: questions go to /admin/support, the answer arrives in the Inbox.
             It is sent with fetch, so the page behind it (e.g. a half-written project idea) stays as it is. --}}
        <div x-show="helpModalOpen" x-transition.opacity.duration.200ms class="{{ $modalOverlay }}" style="display: none;">
            <div class="absolute inset-0" @click="helpModalOpen = false" aria-hidden="true"></div>
            <div
                x-show="helpModalOpen"
                x-transition
                x-trap="helpModalOpen"
                x-data="{
                    message: '',
                    error: '',
                    sending: false,
                    sent: false,
                    async send() {
                        if (this.sending) return;
                        this.sending = true;
                        this.error = '';
                        try {
                            const response = await fetch(@js(route('help.ask')), {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Content-Type': 'application/json', 'Accept': 'application/json' },
                                body: JSON.stringify({ message: this.message }),
                            });
                            const data = await response.json().catch(() => ({}));
                            if (response.ok) {
                                this.sent = true;
                                this.message = '';
                            } else if ([401, 419].includes(response.status)) {
                                this.error = 'Halaman ini sudah kedaluwarsa. Salin pertanyaanmu, lalu muat ulang halaman.';
                            } else {
                                this.error = data.errors && data.errors.message ? data.errors.message[0] : 'Pertanyaanmu belum terkirim. Coba lagi ya.';
                            }
                        } catch (e) {
                            this.error = 'Koneksi terputus. Coba kirim lagi ya.';
                        }
                        this.sending = false;
                    },
                }"
                role="dialog"
                aria-modal="true"
                aria-labelledby="help-modal-title"
                class="{{ $modalPanel }} max-w-xl sm:h-[36rem]"
            >
                <div class="{{ $modalHead }}">
                    <div class="min-w-0">
                        <h2 id="help-modal-title" class="{{ $modalTitle }}">Bantuan</h2>
                        <p class="mt-1 text-sm text-zinc-400">Panduan singkat, atau tanya langsung ke tim ideora.</p>
                    </div>
                    <button type="button" @click="helpModalOpen = false" class="{{ $closeBtn }}" aria-label="Tutup bantuan">
                        <x-dash.icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <div class="shrink-0 px-5 pt-4 sm:px-6">
                    <div role="tablist" aria-label="Bagian bantuan" class="{{ $tabList }} grid-cols-2">
                        <button type="button" role="tab" id="help-tab-guide" aria-controls="help-panel-guide" :aria-selected="activeHelpTab === 'guide'" @click="activeHelpTab = 'guide'" class="{{ $tabBtn }}" :class="activeHelpTab === 'guide' ? @js($tabOn) : @js($tabOff)">
                            <x-dash.icon name="info" class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Panduan</span>
                        </button>
                        <button type="button" role="tab" id="help-tab-ask" aria-controls="help-panel-ask" :aria-selected="activeHelpTab === 'ask'" @click="activeHelpTab = 'ask'" class="{{ $tabBtn }}" :class="activeHelpTab === 'ask' ? @js($tabOn) : @js($tabOff)">
                            <x-dash.icon name="message" class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Tanya tim</span>
                        </button>
                    </div>
                </div>

                <div class="{{ $modalBody }}">
                    <div id="help-panel-guide" role="tabpanel" aria-labelledby="help-tab-guide" x-show="activeHelpTab === 'guide'" class="space-y-7">
                        <section aria-labelledby="help-tokens-title">
                            <div class="flex items-center gap-2.5">
                                <span class="{{ $helpIcon }}"><x-dash.icon name="gem" class="h-4 w-4" /></span>
                                <h3 id="help-tokens-title" class="{{ $sectionTitle }}">Cara kerja token</h3>
                            </div>
                            <p class="mt-3 text-sm leading-relaxed text-zinc-400">Token hanya terpakai saat AI bekerja:</p>
                            <ul class="mt-2 space-y-1.5 text-sm text-zinc-400">
                                <li class="flex gap-2.5"><span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-zinc-500" aria-hidden="true"></span><span>Membuat proyek baru: <strong class="font-medium text-zinc-200">10 token</strong></span></li>
                                <li class="flex gap-2.5"><span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-zinc-500" aria-hidden="true"></span><span>Mengubah proyek lewat chat: <strong class="font-medium text-zinc-200">{{ $editCost }} token</strong></span></li>
                                <li class="flex gap-2.5"><span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-zinc-500" aria-hidden="true"></span><span>Membuat tampilan: <strong class="font-medium text-emerald-300">gratis</strong> untuk yang pertama di tiap proyek, lalu <strong class="font-medium text-zinc-200">{{ \App\Services\ProjectStudio::UI_COST }} token</strong></span></li>
                                <li class="flex gap-2.5"><span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-zinc-500" aria-hidden="true"></span><span>Mengunduh atau menyalin hasilnya: <strong class="font-medium text-emerald-300">gratis</strong></span></li>
                            </ul>
                        </section>

                        <section aria-labelledby="help-export-title">
                            <div class="flex items-center gap-2.5">
                                <span class="{{ $helpIcon }}"><x-dash.icon name="code" class="h-4 w-4" /></span>
                                <h3 id="help-export-title" class="{{ $sectionTitle }}">Pakai di Cursor atau VS Code</h3>
                            </div>
                            <ol class="mt-3 space-y-2.5 text-sm leading-relaxed text-zinc-400">
                                <li class="flex gap-3"><span class="{{ $stepNum }}">1</span><span>Buka proyekmu, lalu pilih tab <strong class="font-medium text-zinc-200">Ekspor ke AI</strong>. Di HP, ketuk <strong class="font-medium text-zinc-200">Hasil</strong> dulu, lalu geser deretan tabnya.</span></li>
                                <li class="flex gap-3"><span class="{{ $stepNum }}">2</span><span>Klik <strong class="font-medium text-zinc-200">Unduh file</strong>, lalu simpan di folder utama proyek kodinganmu.</span></li>
                                <li class="flex gap-3">
                                    <span class="{{ $stepNum }}">3</span>
                                    <span class="min-w-0">
                                        Sebut file itu di prompt AI-mu, misalnya:
                                        <code class="mt-2 block break-words rounded-lg border border-white/10 bg-black/30 px-3 py-2 font-mono text-xs text-violet-200">Baca file nama-proyek-ai-context.md, lalu kerjakan task pertama pada roadmap.</code>
                                    </span>
                                </li>
                            </ol>
                        </section>

                        <section aria-labelledby="help-faq-title">
                            <div class="flex items-center gap-2.5">
                                <span class="{{ $helpIcon }}"><x-dash.icon name="help" class="h-4 w-4" /></span>
                                <h3 id="help-faq-title" class="{{ $sectionTitle }}">Pertanyaan umum</h3>
                            </div>
                            <div class="mt-3 space-y-2">
                                {{-- The padding sits on <summary> and the answer, so the whole row is the tap target --}}
                                @foreach ($faqs as $faq)
                                    <details class="group rounded-xl border border-white/10 bg-white/[0.02]">
                                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-xl px-4 py-3 text-sm font-medium text-white group-open:pb-2 [&::-webkit-details-marker]:hidden">
                                            <span>{{ $faq['q'] }}</span>
                                            <x-dash.icon name="chevron-down" class="h-4 w-4 shrink-0 text-zinc-500 transition-transform group-open:rotate-180" />
                                        </summary>
                                        <p class="px-4 pb-3 text-sm leading-relaxed text-zinc-400">{{ $faq['a'] }}</p>
                                    </details>
                                @endforeach
                            </div>
                        </section>
                    </div>

                    <div id="help-panel-ask" role="tabpanel" aria-labelledby="help-tab-ask" x-show="activeHelpTab === 'ask'" style="display: none;">
                        <form id="help-ask-form" x-show="! sent" @submit.prevent="send()">
                            <label for="help-message" class="{{ $label }}">Pertanyaanmu</label>
                            <textarea
                                id="help-message"
                                x-model="message"
                                required
                                minlength="10"
                                maxlength="2000"
                                aria-describedby="help-message-hint help-message-error"
                                placeholder="Ceritakan apa yang mau kamu lakukan dan apa yang terjadi."
                                class="{{ $input }} h-40 resize-none leading-relaxed sm:h-56"
                            ></textarea>
                            <p id="help-message-error" role="alert" class="mt-1 text-xs text-red-400" x-show="error" x-text="error" style="display: none;"></p>
                            <p id="help-message-hint" class="mt-1.5 text-xs text-zinc-400">Balasan dari tim akan muncul di Inbox kamu.</p>
                        </form>

                        <div role="status" x-show="sent" class="flex flex-col items-center gap-3 py-12 text-center" style="display: none;">
                            <span class="flex h-11 w-11 items-center justify-center rounded-2xl border border-emerald-500/25 bg-emerald-500/10 text-emerald-300"><x-dash.icon name="check" class="h-5 w-5" stroke="2.2" /></span>
                            <div>
                                <p class="text-sm font-medium text-white">Pertanyaanmu sudah terkirim</p>
                                <p class="mt-1 text-xs text-zinc-400">Balasan dari tim akan muncul di Inbox kamu.</p>
                            </div>
                            <x-dash.button size="sm" x-on:click="sent = false">Tulis pertanyaan lain</x-dash.button>
                        </div>
                    </div>
                </div>

                <div class="{{ $modalFoot }}">
                    <x-dash.button variant="secondary" x-on:click="helpModalOpen = false">Tutup</x-dash.button>
                    <x-dash.button type="submit" form="help-ask-form" variant="primary" icon="send" x-show="activeHelpTab === 'ask' && ! sent" x-bind:disabled="sending" style="display: none;">
                        <span x-text="sending ? 'Mengirim…' : 'Kirim'">Kirim</span>
                    </x-dash.button>
                </div>
            </div>
        </div>

        @if ($isOwner)
            {{-- ================= CONFIRM: DELETE WORKSPACE ================= --}}
            <div x-show="deleteWorkspaceModalOpen" x-transition.opacity.duration.200ms class="{{ $confirmOverlay }}" style="display: none;">
                <div class="absolute inset-0" @click="deleteWorkspaceModalOpen = false; deleteConfirmText = ''" aria-hidden="true"></div>
                <div x-show="deleteWorkspaceModalOpen" x-transition x-trap="deleteWorkspaceModalOpen" role="alertdialog" aria-modal="true" aria-labelledby="delete-workspace-title" aria-describedby="delete-workspace-desc" class="{{ $modalPanel }} max-w-md">
                    <form action="{{ route('workspaces.delete') }}" method="POST" class="m-0 flex min-h-0 flex-1 flex-col" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
                        @csrf
                        <div class="{{ $modalHead }}">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="{{ $dangerTile }}"><x-dash.icon name="trash" class="h-[18px] w-[18px]" /></span>
                                <div class="min-w-0">
                                    <h2 id="delete-workspace-title" class="{{ $modalTitle }}">Hapus workspace?</h2>
                                    <p id="delete-workspace-desc" class="mt-1 text-sm leading-relaxed text-zinc-400">Workspace <strong class="font-medium text-white">{{ $currentWorkspace->name ?? '' }}</strong> beserta semua proyek, skema database, tech stack, riwayat transaksi, dan saldo tokennya akan dihapus permanen. Tindakan ini tidak bisa dibatalkan.</p>
                                </div>
                            </div>
                            <button type="button" @click="deleteWorkspaceModalOpen = false; deleteConfirmText = ''" class="{{ $closeBtn }}" aria-label="Tutup">
                                <x-dash.icon name="x" class="h-4 w-4" />
                            </button>
                        </div>

                        <div class="{{ $modalBody }}">
                            <label for="delete-workspace-confirm" class="{{ $label }}">Ketik <span class="rounded bg-red-500/10 px-1.5 py-0.5 font-mono text-red-300">CONFIRM</span> untuk melanjutkan</label>
                            <input
                                id="delete-workspace-confirm"
                                type="text"
                                x-model="deleteConfirmText"
                                autocomplete="off"
                                autocapitalize="characters"
                                spellcheck="false"
                                autofocus
                                placeholder="CONFIRM"
                                class="{{ $input }} font-mono"
                            />
                        </div>

                        <div class="{{ $modalFoot }}">
                            <x-dash.button variant="secondary" x-on:click="deleteWorkspaceModalOpen = false; deleteConfirmText = ''">Batal</x-dash.button>
                            <x-dash.button type="submit" variant="danger" icon="trash" x-bind:disabled="deleteConfirmText !== 'CONFIRM' || busy">Hapus permanen</x-dash.button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- ================= CONFIRM: CANCEL INVITATION ================= --}}
            <div x-show="cancelInviteModalOpen" x-transition.opacity.duration.200ms class="{{ $confirmOverlay }}" style="display: none;">
                <div class="absolute inset-0" @click="cancelInviteModalOpen = false; cancelInviteId = null" aria-hidden="true"></div>
                <div x-show="cancelInviteModalOpen" x-transition x-trap="cancelInviteModalOpen" role="alertdialog" aria-modal="true" aria-labelledby="cancel-invite-title" aria-describedby="cancel-invite-desc" class="{{ $modalPanel }} max-w-md">
                    <form :action="'/dashboard/workspaces/invite/' + cancelInviteId + '/cancel'" method="POST" class="m-0" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
                        @csrf
                        <div class="{{ $modalHead }} pb-5 sm:pb-6">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="{{ $dangerTile }}"><x-dash.icon name="mail" class="h-[18px] w-[18px]" /></span>
                                <div class="min-w-0">
                                    <h2 id="cancel-invite-title" class="{{ $modalTitle }}">Batalkan undangan?</h2>
                                    <p id="cancel-invite-desc" class="mt-1 text-sm leading-relaxed text-zinc-400">Undangan untuk <strong class="font-medium text-white" x-text="cancelInviteName"></strong> akan dibatalkan, jadi dia tidak bisa bergabung lewat undangan ini lagi.</p>
                                </div>
                            </div>
                            <button type="button" @click="cancelInviteModalOpen = false; cancelInviteId = null" class="{{ $closeBtn }}" aria-label="Tutup">
                                <x-dash.icon name="x" class="h-4 w-4" />
                            </button>
                        </div>

                        <div class="{{ $modalFoot }}">
                            <x-dash.button variant="secondary" x-on:click="cancelInviteModalOpen = false; cancelInviteId = null">Kembali</x-dash.button>
                            <x-dash.button type="submit" variant="danger" x-bind:disabled="busy || cancelInviteId === null">Ya, batalkan</x-dash.button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- ================= CONFIRM: REMOVE MEMBER (was a native confirm()) ================= --}}
            <div x-show="kickMemberModalOpen" x-transition.opacity.duration.200ms class="{{ $confirmOverlay }}" style="display: none;">
                <div class="absolute inset-0" @click="kickMemberModalOpen = false" aria-hidden="true"></div>
                <div x-show="kickMemberModalOpen" x-transition x-trap="kickMemberModalOpen" role="alertdialog" aria-modal="true" aria-labelledby="kick-member-title" aria-describedby="kick-member-desc" class="{{ $modalPanel }} max-w-md">
                    <form :action="kickMemberUrl" method="POST" class="m-0" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
                        @csrf
                        <div class="{{ $modalHead }} pb-5 sm:pb-6">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="{{ $dangerTile }}"><x-dash.icon name="users" class="h-[18px] w-[18px]" /></span>
                                <div class="min-w-0">
                                    <h2 id="kick-member-title" class="{{ $modalTitle }}">Keluarkan anggota?</h2>
                                    <p id="kick-member-desc" class="mt-1 text-sm leading-relaxed text-zinc-400"><strong class="font-medium text-white" x-text="kickMemberName"></strong> akan kehilangan akses ke semua proyek di workspace <strong class="font-medium text-white">{{ $currentWorkspace->name ?? '' }}</strong>. Kamu bisa mengundangnya lagi kapan saja.</p>
                                </div>
                            </div>
                            <button type="button" @click="kickMemberModalOpen = false" class="{{ $closeBtn }}" aria-label="Tutup">
                                <x-dash.icon name="x" class="h-4 w-4" />
                            </button>
                        </div>

                        <div class="{{ $modalFoot }}">
                            <x-dash.button variant="secondary" x-on:click="kickMemberModalOpen = false">Batal</x-dash.button>
                            <x-dash.button type="submit" variant="danger" x-bind:disabled="busy || ! kickMemberUrl">Ya, keluarkan</x-dash.button>
                        </div>
                    </form>
                </div>
            </div>
        @else
            {{-- ================= CONFIRM: LEAVE WORKSPACE ================= --}}
            <div x-show="leaveWorkspaceModalOpen" x-transition.opacity.duration.200ms class="{{ $confirmOverlay }}" style="display: none;">
                <div class="absolute inset-0" @click="leaveWorkspaceModalOpen = false" aria-hidden="true"></div>
                <div x-show="leaveWorkspaceModalOpen" x-transition x-trap="leaveWorkspaceModalOpen" role="alertdialog" aria-modal="true" aria-labelledby="leave-workspace-title" aria-describedby="leave-workspace-desc" class="{{ $modalPanel }} max-w-md">
                    <form action="{{ route('workspaces.leave') }}" method="POST" class="m-0" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
                        @csrf
                        <div class="{{ $modalHead }} pb-5 sm:pb-6">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="{{ $dangerTile }}"><x-dash.icon name="logout" class="h-[18px] w-[18px]" /></span>
                                <div class="min-w-0">
                                    <h2 id="leave-workspace-title" class="{{ $modalTitle }}">Keluar dari workspace?</h2>
                                    <p id="leave-workspace-desc" class="mt-1 text-sm leading-relaxed text-zinc-400">Kamu akan kehilangan akses ke semua proyek di <strong class="font-medium text-white">{{ $currentWorkspace->name ?? 'workspace ini' }}</strong>. Untuk bergabung lagi, pemiliknya perlu mengundangmu kembali.</p>
                                </div>
                            </div>
                            <button type="button" @click="leaveWorkspaceModalOpen = false" class="{{ $closeBtn }}" aria-label="Tutup">
                                <x-dash.icon name="x" class="h-4 w-4" />
                            </button>
                        </div>

                        <div class="{{ $modalFoot }}">
                            <x-dash.button variant="secondary" x-on:click="leaveWorkspaceModalOpen = false">Batal</x-dash.button>
                            <x-dash.button type="submit" variant="danger" icon="logout" x-bind:disabled="busy">Ya, keluar</x-dash.button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        {{-- ================= FLASH TOAST ================= --}}
        {{-- Shows session success/error, plus validation errors of this layout's own forms (name: profile and
             workspace forms, email: invite), which used to fail silently. Page forms show their own errors. --}}
        @php
            $layoutFormError = isset($errors) ? ($errors->first('name') ?: $errors->first('email')) : null;
            $toastMessage = session('success') ?: (session('error') ?: ($layoutFormError ?: null));
            $toastIsError = ! session('success') && $toastMessage;
        @endphp
        @if ($toastMessage)
            <div
                x-data="{ show: false }"
                x-init="$nextTick(() => show = true); setTimeout(() => show = false, {{ $toastIsError ? 7000 : 5000 }})"
                x-show="show"
                x-transition:enter="transition duration-300 ease-out"
                x-transition:enter-start="translate-y-2 opacity-0"
                x-transition:enter-end="translate-y-0 opacity-100"
                x-transition:leave="transition duration-200 ease-in"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                role="{{ $toastIsError ? 'alert' : 'status' }}"
                class="fixed inset-x-4 bottom-4 z-110 sm:inset-x-auto sm:bottom-5 sm:right-5 sm:w-96"
                style="display: none;"
            >
                <div @class([
                    'flex items-start gap-3 rounded-xl border bg-[#100f1b]/95 p-3.5 shadow-2xl shadow-black/50 backdrop-blur-md',
                    'border-emerald-500/25' => ! $toastIsError,
                    'border-red-500/25' => $toastIsError,
                ])>
                    <span @class([
                        'mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full border',
                        'border-emerald-500/25 bg-emerald-500/10 text-emerald-300' => ! $toastIsError,
                        'border-red-500/25 bg-red-500/10 text-red-300' => $toastIsError,
                    ])>
                        <x-dash.icon :name="$toastIsError ? 'alert' : 'check'" class="h-3.5 w-3.5" stroke="2.2" />
                    </span>
                    <p class="min-w-0 flex-1 break-words pt-0.5 text-sm leading-relaxed text-zinc-200">{{ $toastMessage }}</p>
                    <button type="button" @click="show = false" class="-mr-1 -mt-1 inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-white/[0.06] hover:text-white" aria-label="Tutup notifikasi">
                        <x-dash.icon name="x" class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>
        @endif

        @livewireScripts
    </body>
</html>
