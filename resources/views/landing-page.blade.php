<!DOCTYPE html>
<html lang="id" class="bg-[#050508] text-white scroll-pt-24 motion-safe:scroll-smooth selection:bg-[#8247e5]/30 selection:text-white">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <script>document.documentElement.classList.add('js');</script>

        <!-- SEO Meta Tags -->
        <title>ideora - Punya Ide Aplikasi? Wujudkan Sekarang</title>
        <meta name="description" content="Bukan cuma PRD. Dari satu ide, ideora merancang tampilan aplikasimu dan membuat prototype yang bisa diklik, lengkap dengan tech stack, database, dan roadmap.">
        <meta name="keywords" content="ideora, AI PRD generator, desain UI aplikasi, prototype aplikasi, skema database, roadmap pengembangan">
        <meta name="author" content="ideora">
        <link rel="canonical" href="{{ url()->current() }}">

        <!-- Open Graph / Meta -->
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:title" content="ideora - Punya Ide Aplikasi? Wujudkan Sekarang">
        <meta property="og:description" content="Dari satu ide jadi PRD, rancangan UI, dan prototype yang bisa diklik.">
        <meta property="og:image" content="{{ asset('assets/icon-images/ideora.png') }}">

        <link rel="icon" type="image/png" href="{{ asset('assets/icon-images/ideora-icon.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('assets/icon-images/ideora-icon.png') }}">

        <!-- Vite Assets -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <!-- Schema.org JSON-LD -->
        <script type="application/ld+json">
        {
          "@@context": "https://schema.org",
          "@@type": "WebApplication",
          "name": "ideora",
          "alternateName": "ideora AI",
          "url": "{{ url('/') }}",
          "logo": "{{ asset('assets/icon-images/ideora.png') }}",
          "description": "Dari satu ide jadi PRD, rancangan UI, prototype yang bisa diklik, tech stack, skema database, roadmap, dan estimasi biaya.",
          "applicationCategory": "DeveloperApplication",
          "operatingSystem": "All"
        }
        </script>

        <style>
            /* Exact Segoe UI Typography: Semibold for headings, Regular for body */
            body, html, * {
                font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, 'Inter', Roboto, sans-serif;
            }
            .font-heading {
                font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, 'Inter', Roboto, sans-serif;
                font-weight: 600;
                letter-spacing: -0.025em;
            }
            .font-body {
                font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, 'Inter', Roboto, sans-serif;
                font-weight: 400;
            }

            /* Luro Exact Grid Pattern */
            .luro-grid {
                background-size: 4rem 4rem;
                background-image: 
                    linear-gradient(to right, rgba(255, 255, 255, 0.045) 1px, transparent 1px),
                    linear-gradient(to bottom, rgba(255, 255, 255, 0.045) 1px, transparent 1px);
                mask-image: radial-gradient(ellipse 65% 50% at 50% 0%, #000 65%, transparent 100%);
                -webkit-mask-image: radial-gradient(ellipse 65% 50% at 50% 0%, #000 65%, transparent 100%);
            }

            /* Exact Luro Purple */
            :root {
                --primary-purple: #8247e5;
                --primary-purple-hover: #905bf5;
                --primary-purple-glow: rgba(130, 71, 229, 0.28);
            }

            /* Shimmer Gradient Text Animation */
            @keyframes shimmer {
                0% { background-position: -200% 0; }
                100% { background-position: 200% 0; }
            }
            .animate-shimmer {
                background: linear-gradient(90deg, #b2a8fd 0%, #8678f9 50%, #c7d2fe 100%);
                background-size: 200% auto;
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                animation: shimmer 4s linear infinite;
            }

            /* "Dipercaya oleh": logos running in a loop */
            @keyframes partner-marquee {
                to { transform: translateX(-50%); }
            }
            .partner-track { animation: partner-marquee 40s linear infinite; }
            [data-partner-marquee]:hover .partner-track { animation-play-state: paused; }
            @media (prefers-reduced-motion: reduce) {
                .partner-track { animation: none; width: 100%; justify-content: center; }
                .partner-track > div { padding-right: 0; }
                .partner-track [data-repeat] { display: none; }
                [data-partner-marquee] { mask-image: none !important; -webkit-mask-image: none !important; }
            }

            /* Ripple Animation */
            @keyframes ripple {
                0% { transform: translate(-50%, -50%) scale(0.9); opacity: 0.35; }
                50% { transform: translate(-50%, -50%) scale(1.05); opacity: 0.15; }
                100% { transform: translate(-50%, -50%) scale(0.9); opacity: 0.35; }
            }
            .animate-pulse-ring {
                animation: ripple 6s ease-in-out infinite;
            }

            /* Floating Background Particle Animation */
            @keyframes float-orb {
                0%, 100% { transform: translateY(0px) translateX(0px); opacity: 0.3; }
                50% { transform: translateY(-25px) translateX(15px); opacity: 0.7; }
            }
            .animate-float-orb-1 {
                animation: float-orb 9s ease-in-out infinite;
            }
            .animate-float-orb-2 {
                animation: float-orb 12s ease-in-out infinite reverse;
            }

            /* Ambient Header Nebula Pulse */
            @keyframes nebula-pulse {
                0%, 100% { transform: translate(-50%, 0) scale(1); opacity: 0.18; }
                50% { transform: translate(-50%, 5%) scale(1.15); opacity: 0.32; }
            }
            .animate-nebula-pulse {
                animation: nebula-pulse 7s ease-in-out infinite;
            }

            /* Hero background: the diagonal spotlight fades in once, then two groups of soft light
               beams sway slowly from the left and right corners (Luro / Aceternity spotlight style) */
            @keyframes spotlight-in {
                0% { opacity: 0; transform: translate(-22%, -22%) scale(0.6); }
                100% { opacity: 0.9; transform: translate(0, 0) scale(1); }
            }
            .animate-spotlight-in {
                opacity: 0;
                animation: spotlight-in 2s ease 0.4s 1 forwards;
            }
            @keyframes hero-beams-fade {
                from { opacity: 0; }
                to { opacity: 1; }
            }
            @keyframes hero-beams-left {
                from { transform: translateX(0); }
                to { transform: translateX(110px); }
            }
            @keyframes hero-beams-right {
                from { transform: translateX(0); }
                to { transform: translateX(-110px); }
            }
            .hero-beams {
                position: absolute;
                inset: 0;
                opacity: 0;
                pointer-events: none;
            }
            .hero-beams-left {
                animation: hero-beams-fade 1.5s ease 0.3s forwards, hero-beams-left 7s ease-in-out 0.3s infinite alternate;
            }
            .hero-beams-right {
                animation: hero-beams-fade 1.5s ease 0.3s forwards, hero-beams-right 7s ease-in-out 0.3s infinite alternate;
            }
            .hero-beam {
                position: absolute;
                top: 0;
                height: 1380px;
            }
            .hero-beams-left .hero-beam { left: 0; }
            .hero-beams-right .hero-beam { right: 0; }
            .hero-beam-wide {
                width: 560px;
                background: radial-gradient(68.54% 68.72% at 55.02% 31.46%, hsla(258, 100%, 85%, 0.11) 0, hsla(258, 100%, 60%, 0.03) 50%, hsla(258, 100%, 45%, 0) 80%);
            }
            .hero-beam-thin {
                width: 240px;
                background: radial-gradient(50% 50% at 50% 50%, hsla(258, 100%, 85%, 0.08) 0, hsla(258, 100%, 60%, 0.02) 80%, transparent 100%);
            }
            .hero-beams-left .hero-beam-wide { transform: translateY(-350px) rotate(-45deg); }
            .hero-beams-left .hero-beam-thin { transform-origin: top left; transform: rotate(-45deg) translate(5%, -50%); }
            .hero-beams-left .hero-beam-thin + .hero-beam-thin { transform: rotate(-45deg) translate(-180%, -70%); }
            .hero-beams-right .hero-beam-wide { transform: translateY(-350px) rotate(45deg); }
            .hero-beams-right .hero-beam-thin { transform-origin: top right; transform: rotate(45deg) translate(-5%, -50%); }
            .hero-beams-right .hero-beam-thin + .hero-beam-thin { transform: rotate(45deg) translate(180%, -70%); }

            /* Slow drifting glow behind the hero headline */
            @keyframes hero-aurora {
                0%, 100% { transform: translate(-60%, 0) scale(1); }
                50% { transform: translate(-40%, 40px) scale(1.15); }
            }
            .animate-hero-aurora {
                animation: hero-aurora 14s ease-in-out infinite;
            }

            /* Section badge text with a moving shine (Luro SectionBadge) */
            @keyframes background-shine {
                from { background-position: 0 0; }
                to { background-position: -200% 0; }
            }
            .badge-shine {
                background-image: linear-gradient(110deg, #a78bfa 45%, #ede9fe 55%, #a78bfa 65%);
                background-size: 250% 100%;
                -webkit-background-clip: text;
                background-clip: text;
                color: transparent;
                animation: background-shine 3s linear infinite;
            }

            @keyframes spin-slow {
                to { transform: rotate(360deg); }
            }
            .animate-spin-slow {
                animation: spin-slow 14s linear infinite;
            }

            @media (prefers-reduced-motion: reduce) {
                .animate-spotlight-in, .hero-beams { opacity: 1; animation: none; }
                .animate-hero-aurora, .animate-nebula-pulse, .badge-shine, .animate-spin-slow { animation: none; }
            }

            /* Scroll-Driven Reveal Classes & Stagger Delays */
            .js .reveal-on-scroll {
                opacity: 0;
                transform: translateY(32px);
                transition: opacity 0.75s cubic-bezier(0.16, 1, 0.3, 1), transform 0.75s cubic-bezier(0.16, 1, 0.3, 1);
                will-change: opacity, transform;
            }
            .js .reveal-on-scroll.is-revealed {
                opacity: 1;
                transform: translateY(0);
            }
            .delay-100 { transition-delay: 100ms; }
            .delay-200 { transition-delay: 200ms; }
            .delay-300 { transition-delay: 300ms; }
            .delay-400 { transition-delay: 400ms; }
            @media (prefers-reduced-motion: reduce) {
                .js .reveal-on-scroll { transform: none; transition: opacity 0.3s linear; }
            }

            /* Cursor Spotlight Glow */
            #cursor-spotlight {
                position: fixed;
                top: 0;
                left: 0;
                width: 650px;
                height: 650px;
                border-radius: 50%;
                pointer-events: none;
                background: radial-gradient(circle, rgba(130, 71, 229, 0.14) 0%, rgba(130, 71, 229, 0.03) 45%, transparent 70%);
                transform: translate3d(-325px, -325px, 0);
                will-change: transform;
                z-index: 1;
                opacity: 0;
                transition: opacity 0.3s ease;
            }
            #cursor-spotlight.is-visible { opacity: 1; }
            @media (hover: none), (prefers-reduced-motion: reduce) {
                #cursor-spotlight { display: none; }
            }

            /* Custom Slim Code Scrollbar */
            .code-scrollbar::-webkit-scrollbar {
                width: 6px;
                height: 6px;
            }
            .code-scrollbar::-webkit-scrollbar-track {
                background: rgba(255, 255, 255, 0.02);
            }
            .code-scrollbar::-webkit-scrollbar-thumb {
                background: rgba(130, 71, 229, 0.35);
                border-radius: 4px;
            }
            .code-scrollbar::-webkit-scrollbar-thumb:hover {
                background: rgba(130, 71, 229, 0.6);
            }
            /* Luro BorderBeam: a short light travelling around the demo card. The gradient layer only rotates
               (transform), so the frame is never repainted while it moves. */
            .border-beam {
                position: absolute;
                inset: -4px;
                padding: 2px;
                overflow: hidden;
                border-radius: inherit;
                pointer-events: none;
                -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
                -webkit-mask-composite: xor;
                mask: linear-gradient(#000 0 0) content-box exclude, linear-gradient(#000 0 0);
            }
            .border-beam::before {
                content: '';
                position: absolute;
                left: 50%;
                top: 50%;
                width: 150%;
                aspect-ratio: 1;
                background: conic-gradient(transparent 0deg 290deg, rgba(156, 64, 255, 0.95) 335deg, rgba(255, 170, 64, 0.9) 352deg, transparent 360deg);
                transform: translate(-50%, -50%) rotate(0deg);
                animation: border-beam 9s linear infinite;
                will-change: transform;
            }
            @keyframes border-beam { to { transform: translate(-50%, -50%) rotate(360deg); } }

            /* Cara pakai: blinking caret of the typed text, the Generate button press, items that appear */
            @keyframes caret-blink {
                50% { opacity: 0; }
            }
            .type-caret { animation: caret-blink 1s steps(1) infinite; }
            @keyframes button-press {
                50% { transform: scale(0.92); box-shadow: 0 0 0 6px rgba(130, 71, 229, 0.25); }
            }
            .is-pressed { animation: button-press 0.4s ease; }
            [data-reveal-item] { transition: opacity 0.4s ease, translate 0.4s ease; }
            [data-reveal-item].is-waiting { opacity: 0; translate: 0 6px; }
            @keyframes typing-dot {
                0%, 80%, 100% { opacity: 0.3; transform: translateY(0); }
                40% { opacity: 1; transform: translateY(-2px); }
            }
            .typing-dot { animation: typing-dot 1.2s ease-in-out infinite; }
            .typing-dot:nth-child(2) { animation-delay: 0.15s; }
            .typing-dot:nth-child(3) { animation-delay: 0.3s; }

            @media (prefers-reduced-motion: reduce) {
                .border-beam { display: none; }
                .typing-dot, .type-caret, .is-pressed { animation: none; }
                [data-reveal-item] { transition: none; }
            }
            /* Hero: lines come in one after another */
            @keyframes hero-in {
                from { opacity: 0; transform: translateY(20px); filter: blur(6px); }
                to { opacity: 1; transform: none; filter: blur(0); }
            }
            .hero-in { animation: hero-in 1s cubic-bezier(0.16, 1, 0.3, 1) both; }

            /* Demo card: tilted back until the visitor scrolls; the script eases it upright */
            .js [data-scroll-card-inner] { transform: rotateX(20deg) scale(1.05); will-change: transform; }
            [data-hero-copy] { will-change: transform; }

            /* Card groups: children appear one after another */
            .js [data-stagger] > * { opacity: 0; translate: 0 28px; }
            .js [data-stagger].is-revealed > * { opacity: 1; translate: 0 0; }
            [data-stagger] > * {
                transition: opacity 0.8s cubic-bezier(0.16, 1, 0.3, 1) var(--reveal-delay, 0s), translate 0.8s cubic-bezier(0.16, 1, 0.3, 1) var(--reveal-delay, 0s);
            }

            /* Cards follow the cursor in 3D and lift on hover */
            [data-tilt] {
                transform: perspective(1000px) rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg)) translateY(var(--lift, 0px));
                transition: opacity 0.8s cubic-bezier(0.16, 1, 0.3, 1) var(--reveal-delay, 0s), translate 0.8s cubic-bezier(0.16, 1, 0.3, 1) var(--reveal-delay, 0s),
                    transform 0.6s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.6s ease, background-color 0.3s ease, border-color 0.3s ease;
            }
            [data-tilt].is-tilting {
                transition: opacity 0.8s cubic-bezier(0.16, 1, 0.3, 1) var(--reveal-delay, 0s), translate 0.8s cubic-bezier(0.16, 1, 0.3, 1) var(--reveal-delay, 0s),
                    transform 0.12s ease-out, box-shadow 0.6s ease, background-color 0.3s ease, border-color 0.3s ease;
                box-shadow: 0 30px 60px -24px rgba(130, 71, 229, 0.45);
            }

            @media (prefers-reduced-motion: reduce) {
                .hero-in { animation: none; }
                .js [data-scroll-card-inner] { transform: none; }
                .js [data-stagger] > * { opacity: 1; translate: none; transition: none; }
            }
        </style>
        @include('partials.theme')
    </head>
    <body class="bg-[#050508] text-white min-h-screen font-body antialiased selection:bg-[#8247e5]/30 selection:text-white overflow-x-hidden">
        <a href="#konten" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[200] focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-zinc-900">Langsung ke konten</a>
        
        <!-- Global Interactive Mouse Glow Spotlight -->
        <div id="cursor-spotlight" aria-hidden="true"></div>

        <!-- Hero background: grid, glows and moving light. Clipped to its own box so the oversized
             spotlight never makes the page wider than the screen on phones. -->
        <div class="pointer-events-none absolute inset-x-0 top-0 z-0 h-[1150px] overflow-hidden [mask-image:linear-gradient(to_bottom,#000_70%,transparent)]" aria-hidden="true">
        <div class="absolute inset-0 luro-grid"></div>

        <div class="absolute inset-x-0 top-0 h-[650px] overflow-hidden">
            <div class="absolute top-10 left-1/2 -translate-x-1/2 w-[800px] h-[360px] bg-[#8247e5]/18 blur-[140px] rounded-full animate-nebula-pulse"></div>
            <div class="absolute top-28 left-1/2 w-[450px] h-[300px] bg-indigo-600/15 blur-[130px] rounded-full animate-hero-aurora"></div>
        </div>

        <!-- Moving light beams from both top corners -->
        <div class="hero-beams hero-beams-left">
            <div class="hero-beam hero-beam-wide"></div>
            <div class="hero-beam hero-beam-thin"></div>
            <div class="hero-beam hero-beam-thin"></div>
        </div>
        <div class="hero-beams hero-beams-right">
            <div class="hero-beam hero-beam-wide"></div>
            <div class="hero-beam hero-beam-thin"></div>
            <div class="hero-beam hero-beam-thin"></div>
        </div>

        <!-- Luro / Aceternity diagonal spotlight, fades in on load -->
        <svg class="absolute h-[1500px] w-[138%] lg:w-[84%] -top-40 left-0 md:left-40 md:-top-20 animate-spotlight-in" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 3787 2842" fill="none">
            <g filter="url(#spotlight-filter)">
                <ellipse cx="1924.71" cy="273.501" rx="1924.71" ry="273.501" transform="matrix(-0.822377 -0.568943 -0.568943 0.822377 3631.88 2291.09)" fill="rgba(255, 255, 255, 0.5)" fill-opacity="0.18"></ellipse>
            </g>
            <defs>
                <filter id="spotlight-filter" x="0.860352" y="0.838989" width="3785.16" height="2840.26" filterUnits="userSpaceOnUse" color-interpolation-filters="sRGB">
                    <feFlood flood-opacity="0" result="BackgroundImageFix"></feFlood>
                    <feBlend mode="normal" in="SourceGraphic" in2="BackgroundImageFix" result="shape"></feBlend>
                    <feGaussianBlur stdDeviation="151" result="effect1_foregroundBlur_1065_8"></feGaussianBlur>
                </filter>
            </defs>
        </svg>
        </div>

        <!-- Top Purple Ambient Glow with Smooth Breathing Pulse -->
        <div class="fixed top-0 left-1/2 -translate-x-1/2 w-[850px] h-[380px] bg-[#8247e5]/22 blur-[140px] rounded-full pointer-events-none z-0 animate-nebula-pulse" aria-hidden="true"></div>

        <!-- ======================================================== -->
        <!-- 1. FLOATING PILL NAVBAR                                 -->
        <!-- ======================================================== -->
        <header class="fixed inset-x-0 top-3 z-[100] mx-auto max-w-7xl px-3 sm:top-4 sm:px-6">
            <div class="mx-auto flex h-16 items-center justify-between gap-4 rounded-2xl border border-white/10 bg-[#0c0915]/85 pl-3 pr-2.5 shadow-2xl shadow-black/60 backdrop-blur-xl transition-colors sm:pl-4 sm:pr-3">

                <!-- Logo (the image already contains the wordmark; its transparent padding is trimmed with negative margins) -->
                <a href="{{ url('/') }}" class="flex shrink-0 items-center transition-opacity hover:opacity-80" aria-label="ideora, ke beranda">
                    <img src="{{ asset('assets/icon-images/ideora.png') }}" class="-my-4 -ml-7 -mr-8 h-[76px] w-auto max-w-none" alt="ideora">
                </a>

                <!-- Desktop menu -->
                <nav data-scrollspy-nav class="relative hidden items-center gap-1 lg:flex" aria-label="Navigasi utama">
                    {{-- Pill that slides to the menu item of the section being read --}}
                    <span data-nav-indicator class="pointer-events-none absolute left-0 top-1/2 h-10 -translate-y-1/2 rounded-lg bg-white/[0.08] opacity-0 ring-1 ring-inset ring-white/10 transition-[transform,width,opacity] duration-300 ease-out motion-reduce:transition-none" aria-hidden="true"></span>
                    <a href="#studio" data-spy="studio" class="relative rounded-lg px-3.5 py-2 text-[15px] font-medium text-zinc-300 transition-colors hover:bg-white/5 hover:text-white data-active:text-white">Demo</a>
                    <a href="#cara-pakai" data-spy="cara-pakai" class="relative rounded-lg px-3.5 py-2 text-[15px] font-medium text-zinc-300 transition-colors hover:bg-white/5 hover:text-white data-active:text-white">Cara pakai</a>
                    <a href="#harga" data-spy="harga" class="relative rounded-lg px-3.5 py-2 text-[15px] font-medium text-zinc-300 transition-colors hover:bg-white/5 hover:text-white data-active:text-white">Harga</a>
                </nav>

                <!-- Actions: Masuk (+ menu on phones) -->
                <div class="flex shrink-0 items-center gap-2">
                    <x-theme-toggle class="rounded-xl" />
                    <a href="{{ route('login') }}" class="inline-flex h-10 items-center justify-center rounded-xl border border-white/10 bg-white/[0.04] px-5 text-[15px] font-medium text-zinc-100 transition hover:border-white/20 hover:bg-white/10">
                        Masuk
                    </a>
                    <button type="button" id="mobile-menu-button" onclick="toggleMobileMenu()" class="inline-flex h-10 w-10 items-center justify-center rounded-xl text-zinc-300 transition hover:bg-white/10 hover:text-white lg:hidden" aria-label="Buka menu" aria-expanded="false" aria-controls="mobile-menu">
                        <svg id="mobile-menu-icon-open" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="4" y1="7" x2="20" y2="7"></line><line x1="4" y1="12" x2="20" y2="12"></line><line x1="4" y1="17" x2="20" y2="17"></line></svg>
                        <svg id="mobile-menu-icon-close" class="hidden h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"></line><line x1="18" y1="6" x2="6" y2="18"></line></svg>
                    </button>
                </div>
            </div>

            <!-- Mobile menu panel -->
            <div id="mobile-menu" class="mt-2 hidden max-h-[calc(100vh-6rem)] overflow-y-auto rounded-2xl border border-white/10 bg-[#0c0915]/95 p-2 shadow-2xl shadow-black/60 backdrop-blur-xl lg:hidden">
                <nav class="flex flex-col" aria-label="Navigasi utama">
                    <a href="#studio" data-spy="studio" onclick="toggleMobileMenu(false)" class="rounded-xl px-4 py-3 text-base font-medium text-zinc-200 transition hover:bg-white/5 hover:text-white data-active:bg-white/[0.06] data-active:text-white">Demo</a>
                    <a href="#cara-pakai" data-spy="cara-pakai" onclick="toggleMobileMenu(false)" class="rounded-xl px-4 py-3 text-base font-medium text-zinc-200 transition hover:bg-white/5 hover:text-white data-active:bg-white/[0.06] data-active:text-white">Cara pakai</a>
                    <a href="#harga" data-spy="harga" onclick="toggleMobileMenu(false)" class="rounded-xl px-4 py-3 text-base font-medium text-zinc-200 transition hover:bg-white/5 hover:text-white data-active:bg-white/[0.06] data-active:text-white">Harga</a>
                </nav>
            </div>
        </header>

        <!-- ======================================================== -->
        <!-- MAIN CONTENT                                             -->
        <!-- ======================================================== -->
        <main id="konten" tabindex="-1" class="w-full relative z-10 pt-28 outline-none sm:pt-32">

            <!-- ======================================================== -->
            <!-- 2. HERO: the promise + a demo video of the real studio     -->
            <!-- ======================================================== -->
            <section class="mx-auto max-w-6xl px-4 text-center sm:px-6">

                {{-- Copy: comes in one line after another, then drifts up a little while the demo card straightens --}}
                <div data-hero-copy>
                    <a href="#studio" class="hero-in mt-6 inline-flex max-w-full items-center gap-2.5 rounded-full border border-white/10 py-1 pl-2 pr-2 backdrop-blur-lg transition hover:border-white/20 sm:pr-1">
                        <span class="relative flex h-3.5 w-3.5 shrink-0 items-center justify-center rounded-full bg-[#8247e5]/40" aria-hidden="true">
                            <span class="absolute inline-flex h-2.5 w-2.5 rounded-full bg-[#8247e5]/60 motion-safe:animate-ping"></span>
                            <span class="relative h-1.5 w-1.5 rounded-full bg-[#c4b5fd]"></span>
                        </span>
                        <span class="badge-shine truncate text-sm">Generate PRD dan UI</span>
                        <span class="hidden shrink-0 items-center gap-1 rounded-full bg-linear-to-b from-white/20 to-white/10 px-2 py-0.5 text-xs text-zinc-200 sm:inline-flex">
                            Lihat demo
                            <x-dash.icon name="arrow-right" class="h-3.5 w-3.5 text-white/50" />
                        </span>
                    </a>

                    <h1 class="hero-in font-heading mx-auto mt-6 max-w-5xl bg-linear-to-br from-white to-white/55 bg-clip-text pb-2 text-4xl font-semibold leading-[1.1] tracking-[-0.035em] text-transparent text-balance [animation-delay:90ms] sm:text-[3.5rem] lg:text-[4.25rem]">
                        Punya ide aplikasi?<br class="hidden sm:inline"> Wujudkan sekarang.
                    </h1>

                    <p class="hero-in font-body mx-auto mt-5 max-w-3xl text-[15px] leading-relaxed text-zinc-400 text-balance [animation-delay:180ms] sm:text-lg lg:max-w-none xl:text-xl">
                        {{-- From lg up: two lines, the top one clearly longer than the bottom one (smaller screens wrap evenly) --}}
                        <strong class="font-semibold text-white">Lebih dari PRD.</strong> Ideora membantu Anda mengembangkan ide aplikasi melalui desain tampilan, prototype<br class="hidden lg:inline">
                        interaktif, rekomendasi teknologi, struktur database, dan roadmap pengembangan.
                    </p>

                    <div class="hero-in mt-7 flex items-center justify-center [animation-delay:270ms]">
                        <a href="{{ route('register') }}" class="inline-flex h-12 items-center justify-center rounded-xl bg-[#8247e5] px-9 text-[15px] font-semibold text-white shadow-xl shadow-[#8247e5]/35 transition duration-300 hover:-translate-y-0.5 hover:bg-[#905bf5] hover:shadow-2xl hover:shadow-[#8247e5]/50 active:translate-y-0 active:scale-[0.98]">
                            Mulai gratis
                        </a>
                    </div>
                </div>

                {{-- Demo video: a real recording of the studio with the demo project "Aplikasi Kasir UMKM"
                     (PRD result, UI design of all screens, then the prototype being clicked). Files in public/assets/landing.
                     The card starts tilted back and straightens up as the visitor scrolls (Aceternity container scroll). --}}
                <div id="studio" data-scroll-card class="hero-in relative mx-auto mt-10 max-w-5xl scroll-mt-4 [animation-delay:360ms] [perspective:1200px] sm:mt-12">
                    <div class="pointer-events-none absolute left-1/2 top-0 -z-10 h-1/2 w-full -translate-x-1/2 -translate-y-1/4 bg-[#8247e5]/35 blur-[120px]" aria-hidden="true"></div>
                    <div data-scroll-card-inner class="relative rounded-[22px] border-4 border-[#34343c] bg-[#1b1b20] p-1.5 sm:rounded-[30px] sm:p-2.5 md:p-3"
                        style="box-shadow: 0 0 #0000004d, 0 9px 20px #0000004a, 0 37px 37px #00000042, 0 84px 50px #00000026, 0 149px 60px #0000000a, 0 233px 65px #00000003;">
                        <span class="border-beam" aria-hidden="true"></span>
                        <div class="relative aspect-[16/10] overflow-hidden rounded-[14px] bg-[#09090b] ring-1 ring-white/10 sm:rounded-[20px]">
                            <video data-hero-video class="absolute inset-0 h-full w-full object-cover" width="1440" height="900"
                                autoplay muted loop playsinline preload="metadata" poster="{{ asset('assets/landing/demo-poster.webp') }}"
                                aria-label="Demo ideora: PRD yang sudah jadi, rancangan UI semua layar, lalu prototype yang diklik seperti aplikasi sungguhan">
                                <source src="{{ asset('assets/landing/demo.webm') }}" type="video/webm">
                            </video>
                        </div>
                    </div>
                    <p class="mt-6 text-xs text-zinc-400 text-balance sm:text-sm">Rekaman asli studio ideora untuk proyek contoh <span class="whitespace-nowrap">“Aplikasi Kasir UMKM”</span>.</p>
                </div>
            </section>

            <!-- ======================================================== -->
            <!-- 3. DIPERCAYA OLEH: partner logos, black and white, looping -->
            <!-- ======================================================== -->
            <section id="dipercaya" class="relative py-16 sm:py-20 reveal-on-scroll" aria-labelledby="dipercaya-title">
                <div class="mx-auto max-w-6xl px-6 text-center">
                    <h2 id="dipercaya-title" class="font-heading text-lg text-zinc-300 sm:text-xl">Dipercaya oleh</h2>

                    @php
                        // Black-and-white logos on a transparent background (public/assets/partners).
                        // h = display height in px, picked so every logo gets about the same visual area.
                        $partners = [
                            ['name' => 'Universitas Amikom Yogyakarta', 'logo' => 'assets/partners/amikom.png', 'h' => 38],
                            ['name' => 'FireUp Group', 'logo' => 'assets/partners/fireup.png', 'h' => 60],
                            ['name' => 'Arthanta', 'logo' => 'assets/partners/arthanta.png', 'h' => 60],
                            ['name' => 'Sistem Informasi Amikom', 'logo' => 'assets/partners/sistem-informasi.png', 'h' => 36],
                        ];
                        // Optional full-colour artwork next to a logo, named <name>-color.png.
                        // When it is there, light mode shows it while the logo is hovered (theme.css).
                        foreach ($partners as &$partner) {
                            $colour = str_replace('.png', '-color.png', $partner['logo']);
                            $partner['colour'] = is_file(public_path($colour)) ? $colour : null;
                        }
                        unset($partner);
                    @endphp

                    {{-- Screen readers get the names once; the moving strip repeats them and is hidden from them --}}
                    <ul class="sr-only">
                        @foreach ($partners as $partner)
                            <li>{{ $partner['name'] }}</li>
                        @endforeach
                    </ul>

                    <div data-partner-marquee class="relative mt-10 overflow-hidden" aria-hidden="true"
                         style="mask-image: linear-gradient(to right, transparent, #000 12%, #000 88%, transparent);
                                -webkit-mask-image: linear-gradient(to right, transparent, #000 12%, #000 88%, transparent);">
                        {{-- Two identical halves (each holds the logos twice, so one half is wider than any screen):
                             translateX(-50%) then loops without a jump --}}
                        <div class="partner-track flex w-max items-center">
                            @for ($half = 0; $half < 2; $half++)
                                <div class="flex shrink-0 items-center gap-16 pr-16 sm:gap-24 sm:pr-24 lg:gap-32 lg:pr-32" @if ($half) data-repeat @endif>
                                    @for ($round = 0; $round < 2; $round++)
                                        @foreach ($partners as $partner)
                                            <span class="partner-logo relative flex shrink-0" style="--h: {{ $partner['h'] }}px" @if ($round) data-repeat @endif>
                                                @if ($partner['colour'])
                                                    <img src="{{ asset($partner['colour']) }}" alt="" decoding="async" draggable="false" class="partner-colour absolute inset-0 h-full w-full select-none object-contain opacity-0 transition-opacity duration-300">
                                                @endif
                                                <img src="{{ asset($partner['logo']) }}" alt="" decoding="async" draggable="false"
                                                     class="h-[calc(var(--h)*0.8)] w-auto max-w-none select-none opacity-70 transition-opacity duration-300 hover:opacity-100 sm:h-(--h)">
                                            </span>
                                        @endforeach
                                    @endfor
                                </div>
                            @endfor
                        </div>
                    </div>
                </div>
            </section>

            <!-- ======================================================== -->
            <!-- 5. CARA PAKAI: generate, export one file, give it to a coding agent -->
            <!-- ======================================================== -->
            {{-- Each step plays a small demo once when it scrolls into view (script "CARA PAKAI" below).
                 The markup holds the final state, so without the script or with reduced motion it shows at once.
                 Animated text is hidden from screen readers and repeated in an sr-only sentence. --}}
            <section id="cara-pakai" class="py-20 sm:py-24 reveal-on-scroll" aria-labelledby="cara-pakai-title">
                <div class="mx-auto max-w-6xl px-4 sm:px-6">
                    <div class="mx-auto mb-12 max-w-2xl text-center sm:mb-14">
                        <span class="inline-flex rounded-full bg-[#8247e5]/20 px-4 py-1 text-sm font-medium"><span class="badge-shine">Cara pakai</span></span>
                        <h2 id="cara-pakai-title" class="font-heading mt-6 text-2xl font-semibold leading-snug tracking-tight text-white text-balance md:text-4xl lg:text-5xl">
                            Sekali ekspor, coding agent langsung paham proyekmu
                        </h2>
                        <p class="font-body mt-4 text-base leading-relaxed text-zinc-400 text-pretty md:text-lg">
                            Nggak perlu lagi nulis prompt panjang dan jelasin aplikasimu dari nol. Satu file dari ideora sudah berisi semua yang dibutuhkan coding agent.
                        </p>
                    </div>

                    @php
                        // What the generation holds (the exported file has no UI design, so step 3 does not mention it)
                        $buildItems = [['PRD', 'file'], ['Tampilan', 'monitor'], ['Database', 'database'], ['Roadmap', 'list-checks'], ['Biaya', 'wallet']];
                        $agentCommand = 'Buatkan aplikasi sesuai kasir-umkm-ai-context.md';
                        // Before / after, paired per topic so each row reads as one comparison
                        $comparison = [
                            ['topic' => 'Menjelaskan ide', 'without' => 'Jelasin ide yang sama berkali-kali', 'with' => 'Sekali kasih file, agent paham semuanya'],
                            ['topic' => 'Konteks', 'without' => 'AI lupa konteks di tengah jalan', 'with' => 'Konteks tersimpan di file, dikerjakan urut per task'],
                            ['topic' => 'Fitur & database', 'without' => 'Fitur dan database nggak nyambung', 'with' => 'PRD, database, dan task saling nyambung'],
                            ['topic' => 'Kalau mau ubah', 'without' => 'Bolak-balik revisi, waktu dan token AI terbuang', 'with' => 'Chat di ideora, lalu ekspor ulang'],
                        ];
                    @endphp

                    {{-- Three steps in one panel: stacked rows on phones, three columns split by a hairline from lg.
                         Every demo box has the same height, so the step titles line up. --}}
                    <ol data-stagger class="grid divide-y divide-white/[0.08] overflow-hidden rounded-2xl border border-white/[0.08] bg-[#100f1b] lg:grid-cols-3 lg:divide-x lg:divide-y-0">
                        {{-- 1. Write the idea --}}
                        <li data-how-step class="flex flex-col p-6 sm:p-8">
                            <div class="flex h-48 flex-col justify-center gap-3 rounded-xl border border-white/[0.06] bg-black/25 p-4">
                                <p class="sr-only">Contoh ide yang ditulis: Aplikasi kasir untuk UMKM.</p>
                                <div class="rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2.5" aria-hidden="true">
                                    <span class="block text-[11px] text-zinc-400">Ide aplikasimu</span>
                                    <span class="mt-1 flex h-5 items-center text-sm text-white"><span data-type data-speed="55">Aplikasi kasir untuk UMKM</span><span class="type-caret ml-0.5 inline-block h-4 w-px bg-[#c4b5fd]"></span></span>
                                </div>
                                <span data-press class="inline-flex h-8 items-center self-end rounded-lg bg-[#8247e5] px-3.5 text-xs font-semibold text-white" aria-hidden="true">Generate</span>
                            </div>
                            <span class="mt-7 text-xs font-medium text-[#c4b5fd]">Langkah 1</span>
                            <h3 class="font-heading mt-1.5 text-lg font-semibold text-white">Tulis idemu</h3>
                            <p class="mt-2 text-sm leading-relaxed text-zinc-400 text-pretty">Satu kalimat juga cukup, misalnya “aplikasi kasir untuk UMKM”.</p>
                        </li>

                        {{-- 2. ideora builds the plan --}}
                        <li data-how-step data-gap="420" class="flex flex-col p-6 sm:p-8">
                            <div class="flex h-48 flex-col rounded-xl border border-white/[0.06] bg-black/25 p-4">
                                <p class="sr-only">Hasilnya: PRD, tampilan, database, roadmap, dan biaya.</p>
                                <p class="flex items-center justify-between gap-2 text-[11px] text-zinc-400" aria-hidden="true">
                                    <span>Kasir UMKM</span>
                                    <span data-hide-when-done hidden class="flex items-center gap-1">Menyusun <span class="flex gap-0.5"><span class="typing-dot h-1 w-1 rounded-full bg-zinc-400"></span><span class="typing-dot h-1 w-1 rounded-full bg-zinc-400"></span><span class="typing-dot h-1 w-1 rounded-full bg-zinc-400"></span></span></span>
                                    <span data-show-when-done class="text-emerald-300">Siap</span>
                                </p>
                                <ul class="mt-2.5 flex flex-col" aria-hidden="true">
                                    @foreach ($buildItems as [$label, $icon])
                                        <li data-reveal-item class="flex h-6 items-center gap-2.5 text-[13px] text-zinc-200">
                                            <x-dash.icon :name="$icon" class="h-3.5 w-3.5 shrink-0 text-zinc-500" />
                                            {{ $label }}
                                            <x-dash.icon name="check" class="ml-auto h-3.5 w-3.5 shrink-0 text-emerald-300" stroke="2.5" />
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                            <span class="mt-7 text-xs font-medium text-[#c4b5fd]">Langkah 2</span>
                            <h3 class="font-heading mt-1.5 text-lg font-semibold text-white">ideora menyusun semuanya</h3>
                            <p class="mt-2 text-sm leading-relaxed text-zinc-400 text-pretty">PRD standar, rancangan tampilan, tech stack, database, roadmap per task, sampai estimasi biaya.</p>
                        </li>

                        {{-- 3. Export and give it to a coding agent (a generic terminal, not a real product) --}}
                        <li id="ekspor" data-how-step data-gap="650" class="flex scroll-mt-24 flex-col p-6 sm:p-8">
                            <div class="flex h-48 flex-col overflow-hidden rounded-xl border border-white/[0.06] bg-black/40">
                                <p class="shrink-0 border-b border-white/[0.06] px-3 py-2 font-mono text-[11px] text-zinc-400" aria-hidden="true">~/kasir-umkm</p>
                                <p class="sr-only">Contoh: kamu menulis “{{ $agentCommand }}”. Agent membaca PRD, membuat tabel database, lalu lanjut membuat halaman kasir.</p>
                                <div class="flex flex-col gap-1.5 p-3 font-mono text-xs leading-relaxed" aria-hidden="true">
                                    <p class="break-words text-zinc-100"><span class="text-[#c4b5fd]">&gt;</span> <span data-type data-speed="38">{{ $agentCommand }}</span></p>
                                    <p data-reveal-item class="text-emerald-300">✓ Membaca PRD</p>
                                    <p data-reveal-item class="text-emerald-300">✓ Membuat tabel database</p>
                                    <p data-reveal-item class="flex items-center gap-1.5 text-zinc-300">Membuat halaman kasir <span class="flex gap-0.5"><span class="typing-dot h-1 w-1 rounded-full bg-zinc-400"></span><span class="typing-dot h-1 w-1 rounded-full bg-zinc-400"></span><span class="typing-dot h-1 w-1 rounded-full bg-zinc-400"></span></span></p>
                                </div>
                            </div>
                            <span class="mt-7 text-xs font-medium text-[#c4b5fd]">Langkah 3</span>
                            <h3 class="font-heading mt-1.5 text-lg font-semibold text-white">Ekspor dan kasih ke coding agent</h3>
                            <p class="mt-2 text-sm leading-relaxed text-zinc-400 text-pretty">Unduh satu file .md, taruh di folder proyek, lalu minta agent mulai bekerja. Agent langsung tahu harus bikin apa dan urutannya.</p>
                        </li>
                    </ol>

                    {{-- Before / after: one row per topic. Every cell carries its own padding and the same line height,
                         so first lines align across a row, and from sm the tinted "Pakai ideora" cells stack into one column.
                         On phones the topic sits above its two answers. Column heads are visual only; each cell repeats
                         its column for screen readers. --}}
                    <div id="bedanya" class="mt-20 scroll-mt-24 sm:mt-24">
                        <h3 class="font-heading text-center text-xl font-semibold text-white sm:text-2xl">Bedanya langsung kerasa</h3>
                        <div class="mx-auto mt-8 max-w-5xl overflow-hidden rounded-2xl border border-white/[0.08] bg-[#100f1b]">
                            <div class="grid grid-cols-2 text-sm/6 font-medium sm:grid-cols-[10rem_minmax(0,1fr)_minmax(0,1fr)]" aria-hidden="true">
                                <span class="hidden sm:block"></span>
                                <span class="px-4 py-4 text-zinc-400 sm:px-6">Tanpa rencana</span>
                                <span class="px-4 py-4 font-semibold text-[#c4b5fd] sm:bg-[#8247e5]/[0.08] sm:px-6">Pakai ideora</span>
                            </div>
                            <ul>
                                @foreach ($comparison as $row)
                                    <li class="grid grid-cols-2 border-t border-white/[0.06] sm:grid-cols-[10rem_minmax(0,1fr)_minmax(0,1fr)]">
                                        <h4 class="col-span-2 px-4 pt-4 text-xs/5 font-medium text-zinc-400 sm:col-span-1 sm:px-6 sm:py-4 sm:text-sm/6 sm:text-zinc-300">{{ $row['topic'] }}</h4>
                                        <p class="px-4 pb-4 pt-1 text-sm/6 text-zinc-400 sm:px-6 sm:pt-4"><span class="sr-only">Tanpa rencana: </span>{{ $row['without'] }}</p>
                                        <p class="px-4 pb-4 pt-1 text-sm/6 text-white sm:bg-[#8247e5]/[0.08] sm:px-6 sm:pt-4"><span class="sr-only">Pakai ideora: </span>{{ $row['with'] }}</p>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ======================================================== -->
            <!-- 6. HARGA (same packs and prices as the dashboard)        -->
            <!-- ======================================================== -->
            <section id="harga" class="py-20 sm:py-24 reveal-on-scroll">
                <div class="mx-auto max-w-6xl px-4 sm:px-6">
                    <div class="mx-auto mb-12 max-w-2xl text-center sm:mb-14">
                        <span class="inline-flex rounded-full bg-[#8247e5]/20 px-4 py-1 text-sm font-medium"><span class="badge-shine">Harga</span></span>
                        <h2 class="font-heading mt-6 text-2xl font-semibold leading-snug tracking-tight text-white text-balance md:text-4xl lg:text-5xl">
                            Bayar sekali, pakai kapan saja
                        </h2>
                        <p class="font-body mt-4 text-base leading-relaxed text-zinc-400 text-pretty md:text-lg">
                            Tanpa langganan dan token tidak pernah kedaluwarsa. Proyek baru atau membuat ulang tampilan memakai 10 token, perubahan lewat chat {{ \App\Services\ProjectStudio::EDIT_COST }} token. Tampilan pertama di tiap proyek gratis.
                        </p>
                    </div>

                    @php
                        // Keep in sync with dashboard/pricing.blade.php and config/midtrans.php
                        $packs = [
                            ['name' => 'Paket Starter', 'price' => 'Rp 19.000', 'tokens' => 50, 'text' => 'Cocok buat kamu yang baru mau mencoba merancang ide proyek pertama.', 'popular' => false],
                            ['name' => 'Paket Populer', 'price' => 'Rp 49.000', 'tokens' => 150, 'text' => 'Paling pas untuk mahasiswa dan developer pemula yang mau eksplorasi lebih jauh.', 'popular' => true],
                            ['name' => 'Paket Developer', 'price' => 'Rp 99.000', 'tokens' => 500, 'text' => 'Untuk freelancer, agensi, dan vibecoder yang sering membuat proyek.', 'popular' => false],
                        ];
                    @endphp

                    <div data-stagger class="grid gap-4 md:grid-cols-3 md:items-stretch">
                        @foreach ($packs as $pack)
                            <div data-tilt="5" @class([
                                'relative flex flex-col rounded-2xl border p-7',
                                'border-[#8247e5]/60 bg-[#8247e5]/[0.08] shadow-2xl shadow-[#8247e5]/20' => $pack['popular'],
                                'border-white/10 bg-white/[0.02] hover:border-white/20' => ! $pack['popular'],
                            ])>
                                @if ($pack['popular'])
                                    <span class="absolute -top-3 left-7 rounded-full bg-[#8247e5] px-3 py-1 text-[11px] font-semibold text-white shadow-lg shadow-[#8247e5]/40">Paling populer</span>
                                @endif
                                <h3 class="font-heading text-lg font-semibold text-white">{{ $pack['name'] }}</h3>
                                <p class="mt-2 min-h-[2.5rem] text-sm leading-relaxed text-zinc-400">{{ $pack['text'] }}</p>
                                <p class="mt-6 flex items-baseline gap-1.5">
                                    <span class="font-heading text-4xl font-semibold tracking-tight text-white">{{ $pack['price'] }}</span>
                                </p>
                                <p class="mt-3 flex items-center gap-2 text-sm text-zinc-300">
                                    <img src="{{ asset('assets/icon-images/emerald-icon.png') }}" alt="" class="h-4 w-4 object-contain">
                                    <span><span class="font-semibold text-white">{{ $pack['tokens'] }} token</span> <span class="text-zinc-400">· setara {{ intdiv($pack['tokens'], 10) }} proyek baru</span></span>
                                </p>
                                <a href="{{ auth()->check() ? url('/dashboard/pricing') : route('register') }}" @class([
                                    'mt-8 inline-flex h-10 items-center justify-center rounded-lg text-sm font-semibold transition active:scale-[0.98]',
                                    'bg-[#8247e5] text-white shadow-lg shadow-[#8247e5]/30 hover:bg-[#905bf5]' => $pack['popular'],
                                    'border border-white/10 bg-white/5 text-white hover:bg-white/10' => ! $pack['popular'],
                                ])>Pilih {{ $pack['name'] }}</a>
                            </div>
                        @endforeach
                    </div>

                    <p class="mt-8 text-center text-sm text-zinc-400">
                        Belum mau beli? <a href="{{ route('register') }}" class="font-medium text-[#c4b5fd] underline decoration-[#c4b5fd]/30 underline-offset-4 transition hover:text-white">Daftar gratis</a> dan dapatkan 20 token begitu emailmu terverifikasi, cukup untuk 2 proyek baru.
                    </p>
                </div>
            </section>

            <!-- ======================================================== -->
            <!-- 9. CALL TO ACTION                                        -->
            <!-- ======================================================== -->
            {{-- No background of its own: it continues the page background and fades to the black of the footer --}}
            <section data-spy-end class="relative overflow-hidden bg-linear-to-b from-transparent to-black py-24 text-center sm:py-32 reveal-on-scroll">
                <div class="relative z-10 mx-auto max-w-3xl px-6">
                    <h2 class="font-heading bg-linear-to-br from-white to-white/60 bg-clip-text pb-1 text-3xl font-semibold leading-tight tracking-tight text-transparent text-balance sm:text-5xl lg:text-6xl">
                        Siap mewujudkan idemu?
                    </h2>
                    <p class="font-body mx-auto mt-4 max-w-xl text-base leading-relaxed text-zinc-400 text-pretty md:text-lg">
                        Mulai dari satu kalimat. PRD, rancangan UI, dan prototype-nya biar ideora yang susun.
                    </p>
                    <div class="mt-8 flex justify-center">
                        <a href="{{ route('register') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-[#8247e5] px-8 font-semibold text-white shadow-xl shadow-[#8247e5]/35 transition duration-300 hover:-translate-y-0.5 hover:bg-[#905bf5] hover:shadow-2xl hover:shadow-[#8247e5]/50 active:translate-y-0 active:scale-[0.98]">
                            Mulai gratis
                            <x-dash.icon name="arrow-right" class="h-4 w-4" />
                        </a>
                    </div>
                </div>
            </section>

        </main>

        <!-- ======================================================== -->
        <!-- 11. FOOTER: links + moving stars                           -->
        <!-- ======================================================== -->
        <footer class="relative overflow-hidden bg-black">
            {{-- Small stars that drift, twinkle and sometimes shoot across (canvas, drawn by the script below) --}}
            <canvas data-starfield class="pointer-events-none absolute inset-0 h-full w-full" aria-hidden="true"></canvas>

            @php
                $footerColumns = [
                    'Produk' => [['#studio', 'Demo'], ['#cara-pakai', 'Cara pakai'], ['#harga', 'Harga']],
                    'Fitur' => [['#bedanya', 'Revisi lewat chat'], ['#ekspor', 'File untuk coding agent'], ['#cara-pakai', 'Kerja bareng tim']],
                    'Akun' => [[route('login'), 'Masuk'], [route('register'), 'Daftar gratis'], [route('password.request'), 'Lupa password']],
                ];
            @endphp

            <div class="relative mx-auto max-w-6xl px-6 pt-20 sm:pt-28">
                <div class="flex flex-col gap-14 lg:flex-row lg:justify-between lg:gap-10">
                    {{-- Brand: logo and a short description in body text (the call to action sits right above the footer) --}}
                    <div class="max-w-sm">
                        <a href="{{ url('/') }}" class="flex w-fit" aria-label="ideora, ke beranda">
                            <img src="{{ asset('assets/icon-images/ideora.png') }}" class="-mb-8 -ml-9 -mt-6 h-24 w-auto max-w-none" alt="ideora">
                        </a>
                        <p class="mt-5 text-[15px] leading-relaxed text-zinc-400 sm:text-base">Platform berbasis AI yang membantu proses perencanaan dan pengembangan produk digital secara lebih terstruktur dan efisien.</p>
                    </div>

                    {{-- Link columns --}}
                    {{-- From lg the columns hug their links, so the wider description never squeezes a link onto two lines --}}
                    <div class="grid grid-cols-2 gap-x-10 gap-y-12 sm:grid-cols-3 sm:gap-x-16 lg:grid-cols-[repeat(3,auto)] lg:gap-x-20">
                        @foreach ($footerColumns as $columnTitle => $columnLinks)
                            <nav aria-label="{{ $columnTitle }}">
                                <p class="text-base font-semibold text-white">{{ $columnTitle }}</p>
                                <ul class="mt-6 space-y-4">
                                    @foreach ($columnLinks as [$linkHref, $linkLabel])
                                        <li>
                                            <a href="{{ $linkHref }}" class="text-[15px] text-zinc-400 transition-colors duration-300 hover:text-white sm:text-base">{{ $linkLabel }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </nav>
                        @endforeach
                    </div>
                </div>

                {{-- Faint divider that fades out at both ends --}}
                <div class="mt-20 h-px w-full bg-linear-to-r from-transparent via-white/15 to-transparent sm:mt-28" aria-hidden="true"></div>
                {{-- Small print: one size, regular weight, one muted color --}}
                <div class="flex flex-col gap-2 py-6 text-sm font-normal text-zinc-400 sm:flex-row sm:items-center sm:justify-between">
                    <p>&copy; {{ date('Y') }} ideora. Hak cipta dilindungi.</p>
                    <p>Dibuat oleh ARACA</p>
                </div>
            </div>
        </footer>

        <!-- ======================================================== -->
        <!-- JAVASCRIPT: Interactive 21.st Studio, 3D Scroll & Calc  -->
        <!-- ======================================================== -->
        <script>
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            // ========================================================
            // NAVBAR: mobile menu + border highlight on scroll
            // ========================================================
            function toggleMobileMenu(force) {
                const menu = document.getElementById('mobile-menu');
                const button = document.getElementById('mobile-menu-button');
                if (!menu || !button) return;
                const open = typeof force === 'boolean' ? force : menu.classList.contains('hidden');
                menu.classList.toggle('hidden', !open);
                button.setAttribute('aria-expanded', open ? 'true' : 'false');
                button.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
                document.getElementById('mobile-menu-icon-open').classList.toggle('hidden', open);
                document.getElementById('mobile-menu-icon-close').classList.toggle('hidden', !open);
            }
            document.addEventListener('keydown', (e) => {
                const menu = document.getElementById('mobile-menu');
                if (e.key !== 'Escape' || !menu || menu.classList.contains('hidden')) return;
                const hadFocus = menu.contains(document.activeElement);
                toggleMobileMenu(false);
                if (hadFocus) document.getElementById('mobile-menu-button')?.focus();
            });
            // Close the phone menu when keyboard focus moves out of the header (the open panel would cover it)
            document.querySelector('header')?.addEventListener('focusout', (event) => {
                const menu = document.getElementById('mobile-menu');
                if (!menu || menu.classList.contains('hidden') || !event.relatedTarget) return;
                if (!event.currentTarget.contains(event.relatedTarget)) toggleMobileMenu(false);
            });

            window.addEventListener('scroll', () => {
                const navBar = document.querySelector('header > div');
                if (!navBar) return;
                const scrolled = window.scrollY > 30;
                navBar.classList.toggle('border-purple-500/30', scrolled);
                navBar.classList.toggle('border-white/10', !scrolled);
                navBar.classList.toggle('bg-[#0c0915]/95', scrolled);
                navBar.classList.toggle('shadow-purple-950/30', scrolled);
            }, { passive: true });

            // ========================================================
            // HERO: the demo card tilts back and straightens up as you scroll (Aceternity container scroll).
            // The values ease toward the scroll position every frame, so it stays smooth with any mouse wheel.
            // ========================================================
            (function () {
                const card = document.querySelector('[data-scroll-card]');
                const inner = card && card.querySelector('[data-scroll-card-inner]');
                const copy = document.querySelector('[data-hero-copy]');
                if (!inner || reduceMotion) return;
                let current = -1;
                let raf = 0;
                const goal = () => {
                    const top = card.getBoundingClientRect().top + window.scrollY;
                    const distance = Math.max(240, top - 140);
                    return Math.min(1, Math.max(0, window.scrollY / distance));
                };
                const apply = (p) => {
                    const e = 1 - Math.pow(1 - p, 2);
                    const phone = window.innerWidth < 768;
                    const scale = phone ? 0.94 + 0.06 * e : 1.05 - 0.05 * e;
                    inner.style.transform = `rotateX(${(20 * (1 - e)).toFixed(3)}deg) scale(${scale.toFixed(4)})`;
                    if (copy) copy.style.transform = `translateY(${(-48 * e).toFixed(2)}px)`;
                };
                const tick = () => {
                    const target = goal();
                    current = current < 0 ? target : current + (target - current) * 0.14;
                    if (Math.abs(target - current) < 0.0005) current = target;
                    apply(current);
                    raf = current === target ? 0 : requestAnimationFrame(tick);
                };
                const kick = () => { if (!raf) raf = requestAnimationFrame(tick); };
                window.addEventListener('scroll', kick, { passive: true });
                window.addEventListener('resize', kick);
                kick();
            })();

            // ========================================================
            // HERO: demo video (paused while off screen, no autoplay when reduced motion is preferred)
            // ========================================================
            (function () {
                const video = document.querySelector('[data-hero-video]');
                if (!video) return;
                if (reduceMotion) {
                    video.removeAttribute('autoplay');
                    video.pause();
                    video.controls = true;
                    return;
                }
                if ('IntersectionObserver' in window) {
                    new IntersectionObserver((entries) => {
                        entries.forEach((entry) => {
                            if (entry.isIntersecting) video.play().catch(() => {});
                            else video.pause();
                        });
                    }, { threshold: 0.2 }).observe(video);
                }
            })();

            // ========================================================
            // NAVBAR: the menu item of the section being read lights up (a pill slides along on desktop)
            // ========================================================
            (function () {
                const sections = [['studio', '#studio'], ['cara-pakai', '#cara-pakai'], ['harga', '#harga'], [null, '[data-spy-end]']]
                    .map(([key, selector]) => ({ key, el: document.querySelector(selector) }))
                    .filter((section) => section.el);
                const nav = document.querySelector('[data-scrollspy-nav]');
                const pill = nav && nav.querySelector('[data-nav-indicator]');
                const items = Array.from(document.querySelectorAll('[data-spy]'));
                let active;
                let frame = 0;

                const placePill = () => {
                    if (!pill) return;
                    const target = active && nav.querySelector(`[data-spy="${active}"]`);
                    if (!target || !target.offsetWidth) {
                        pill.style.opacity = '0';
                        return;
                    }
                    const appearing = pill.style.opacity !== '1';
                    if (appearing) pill.style.transition = 'none';
                    pill.style.width = `${target.offsetWidth}px`;
                    pill.style.transform = `translateX(${target.getBoundingClientRect().left - nav.getBoundingClientRect().left}px)`;
                    if (appearing) {
                        void pill.offsetWidth;
                        pill.style.transition = '';
                    }
                    pill.style.opacity = '1';
                };
                const update = () => {
                    frame = 0;
                    const line = window.innerHeight * 0.4;
                    let current = null;
                    sections.forEach((section) => {
                        if (section.el.getBoundingClientRect().top <= line) current = section.key;
                    });
                    if (current === active) return;
                    active = current;
                    items.forEach((item) => {
                        const on = item.dataset.spy === active;
                        item.toggleAttribute('data-active', on);
                        if (item.tagName === 'A') {
                            if (on) item.setAttribute('aria-current', 'true');
                            else item.removeAttribute('aria-current');
                        }
                    });
                    placePill();
                };
                window.addEventListener('scroll', () => { if (!frame) frame = requestAnimationFrame(update); }, { passive: true });
                window.addEventListener('resize', placePill);
                update();
            })();


            // ========================================================
            // CARA PAKAI: each step plays its mini demo once when it scrolls into view
            // (typed text, then items that appear one by one). The markup holds the final state:
            // without IntersectionObserver or with reduced motion nothing is hidden.
            // ========================================================
            (function () {
                const steps = Array.from(document.querySelectorAll('[data-how-step]'));
                if (!steps.length || reduceMotion || !('IntersectionObserver' in window)) return;
                const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
                const setDone = (step, done) => {
                    step.querySelectorAll('[data-show-when-done]').forEach((el) => { el.hidden = !done; });
                    step.querySelectorAll('[data-hide-when-done]').forEach((el) => { el.hidden = done; });
                };

                const play = async (step) => {
                    const typed = step.querySelector('[data-type]');
                    if (typed) {
                        const chars = Array.from(typed.dataset.full || '');
                        await wait(300);
                        for (let i = 1; i <= chars.length; i++) {
                            typed.textContent = chars.slice(0, i).join('');
                            await wait(Number(typed.dataset.speed) || 45);
                        }
                    }
                    const press = step.querySelector('[data-press]');
                    if (press) {
                        await wait(250);
                        press.classList.add('is-pressed');
                    }
                    for (const item of step.querySelectorAll('[data-reveal-item]')) {
                        await wait(Number(step.dataset.gap) || 450);
                        item.classList.remove('is-waiting');
                    }
                    setDone(step, true);
                };

                // Start state: empty text, items waiting
                steps.forEach((step) => {
                    const typed = step.querySelector('[data-type]');
                    if (typed) {
                        typed.dataset.full = typed.textContent;
                        typed.textContent = '';
                    }
                    step.querySelectorAll('[data-reveal-item]').forEach((item) => item.classList.add('is-waiting'));
                    setDone(step, false);
                });

                const observer = new IntersectionObserver((entries) => {
                    entries.forEach((entry) => {
                        if (!entry.isIntersecting) return;
                        observer.unobserve(entry.target);
                        play(entry.target);
                    });
                }, { threshold: 0.5 });
                steps.forEach((step) => observer.observe(step));
            })();

            // ========================================================
            // CARDS: 3D tilt that follows the cursor, plus a small lift (mouse only)
            // ========================================================
            (function () {
                if (reduceMotion || !window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
                document.querySelectorAll('[data-tilt]').forEach((card) => {
                    const max = Number(card.dataset.tilt) || 6;
                    let frame = 0;
                    card.addEventListener('pointermove', (event) => {
                        const rect = card.getBoundingClientRect();
                        const x = (event.clientX - rect.left) / rect.width - 0.5;
                        const y = (event.clientY - rect.top) / rect.height - 0.5;
                        cancelAnimationFrame(frame);
                        frame = requestAnimationFrame(() => {
                            card.classList.add('is-tilting');
                            card.style.setProperty('--rx', `${(-y * max).toFixed(2)}deg`);
                            card.style.setProperty('--ry', `${(x * max).toFixed(2)}deg`);
                            card.style.setProperty('--lift', '-6px');
                        });
                    });
                    card.addEventListener('pointerleave', () => {
                        cancelAnimationFrame(frame);
                        card.classList.remove('is-tilting');
                        card.style.setProperty('--rx', '0deg');
                        card.style.setProperty('--ry', '0deg');
                        card.style.setProperty('--lift', '0px');
                    });
                });
            })();

            // ========================================================
            // FOOTER: small stars that drift, twinkle and now and then shoot across
            // ========================================================
            (function () {
                const canvas = document.querySelector('[data-starfield]');
                const ctx = canvas && canvas.getContext && canvas.getContext('2d');
                if (!ctx) return;
                const rand = (a, b) => a + Math.random() * (b - a);
                let stars = [];
                let shooting = null;
                let width = 0;
                let height = 0;
                let raf = 0;
                let visible = false;
                let last = 0;
                let nextShot = 2500;

                const resize = () => {
                    const box = canvas.getBoundingClientRect();
                    const dpr = Math.min(window.devicePixelRatio || 1, 2);
                    width = box.width;
                    height = box.height;
                    canvas.width = Math.round(width * dpr);
                    canvas.height = Math.round(height * dpr);
                    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                    const count = Math.round(Math.min(220, (width * height) / 3000));
                    stars = Array.from({ length: count }, () => ({
                        x: Math.random() * width,
                        y: Math.random() * height,
                        r: Math.random() < 0.85 ? rand(0.35, 0.9) : rand(0.9, 1.6),
                        a: rand(0.3, 0.95),
                        speed: rand(0.6, 2.2),
                        phase: Math.random() * Math.PI * 2,
                        vx: rand(-5, -1.5),
                        vy: rand(-3, -0.6),
                        violet: Math.random() < 0.25,
                    }));
                };

                const draw = (time) => {
                    const dt = last ? Math.min(0.05, (time - last) / 1000) : 0;
                    last = time;
                    ctx.clearRect(0, 0, width, height);
                    for (const s of stars) {
                        s.x += s.vx * dt;
                        s.y += s.vy * dt;
                        if (s.x < -2) s.x = width + 2;
                        if (s.y < -2) s.y = height + 2;
                        const alpha = s.a * (0.55 + 0.45 * Math.sin((time / 1000) * s.speed + s.phase));
                        ctx.fillStyle = s.violet ? `rgba(196, 181, 253, ${alpha})` : `rgba(255, 255, 255, ${alpha})`;
                        ctx.beginPath();
                        ctx.arc(s.x, s.y, s.r, 0, Math.PI * 2);
                        ctx.fill();
                    }
                    if (!shooting && time > nextShot && dt > 0) {
                        shooting = { x: rand(width * 0.35, width * 1.05), y: rand(-20, height * 0.35), length: rand(90, 170), speed: rand(520, 820), life: 0 };
                        nextShot = time + rand(3500, 7500);
                    }
                    if (shooting) {
                        shooting.life += dt;
                        const travel = shooting.speed * shooting.life;
                        const x = shooting.x - travel * 0.87;
                        const y = shooting.y + travel * 0.5;
                        const tx = x + shooting.length * 0.87;
                        const ty = y - shooting.length * 0.5;
                        const trail = ctx.createLinearGradient(x, y, tx, ty);
                        trail.addColorStop(0, 'rgba(255, 255, 255, 0.95)');
                        trail.addColorStop(1, 'rgba(196, 181, 253, 0)');
                        ctx.strokeStyle = trail;
                        ctx.lineWidth = 1.3;
                        ctx.beginPath();
                        ctx.moveTo(x, y);
                        ctx.lineTo(tx, ty);
                        ctx.stroke();
                        if (x < -shooting.length || y > height + shooting.length) shooting = null;
                    }
                    raf = visible ? requestAnimationFrame(draw) : 0;
                };

                resize();
                draw(0);
                if (reduceMotion) return;
                new IntersectionObserver((entries) => {
                    visible = entries.some((entry) => entry.isIntersecting);
                    if (visible && !raf) {
                        last = 0;
                        raf = requestAnimationFrame(draw);
                    }
                }).observe(canvas);
                let resizeTimer = 0;
                window.addEventListener('resize', () => {
                    clearTimeout(resizeTimer);
                    resizeTimer = setTimeout(() => { resize(); if (!raf) draw(last); }, 150);
                });
            })();

            // ========================================================
            // SCROLL REVEAL (IntersectionObserver)
            // ========================================================
            document.querySelectorAll('[data-stagger]').forEach((group) => {
                Array.from(group.children).forEach((child, i) => child.style.setProperty('--reveal-delay', `${i * 0.12}s`));
            });
            const revealElements = document.querySelectorAll('.reveal-on-scroll, [data-stagger]');
            if ('IntersectionObserver' in window) {
                const revealObserver = new IntersectionObserver((entries) => {
                    entries.forEach((entry) => {
                        if (entry.isIntersecting) entry.target.classList.add('is-revealed');
                    });
                }, { threshold: 0.12 });
                revealElements.forEach((el) => revealObserver.observe(el));
            } else {
                revealElements.forEach((el) => el.classList.add('is-revealed'));
            }

            // ========================================================
            // Mouse glow spotlight
            // ========================================================
            (function () {
                const spotlight = document.getElementById('cursor-spotlight');
                if (!spotlight || reduceMotion || !window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
                let x = 0;
                let y = 0;
                let frame = 0;
                // transform instead of left/top: no layout work and no layout shift on every mouse move
                window.addEventListener('mousemove', (event) => {
                    x = event.clientX;
                    y = event.clientY;
                    if (frame) return;
                    frame = requestAnimationFrame(() => {
                        spotlight.style.transform = `translate3d(${x - 325}px, ${y - 325}px, 0)`;
                        spotlight.classList.add('is-visible');
                        frame = 0;
                    });
                }, { passive: true });
                document.documentElement.addEventListener('mouseleave', () => spotlight.classList.remove('is-visible'));
            })();
        </script>

    </body>
</html>
