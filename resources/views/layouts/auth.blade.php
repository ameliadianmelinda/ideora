{{-- Layout of the sign-in pages (masuk, daftar, lupa & reset kata sandi): one centered card
     (x-auth.shell) on the dark ideora background, sized to fit one screen without scrolling. --}}
<!DOCTYPE html>
<html lang="id" class="bg-[#050508] [color-scheme:dark]">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <meta name="theme-color" content="#050508">
        <title>@yield('title', 'Masuk') - ideora</title>
        <link rel="icon" type="image/png" href="{{ asset('assets/icon-images/ideora-icon.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('assets/icon-images/ideora-icon.png') }}">

        {{-- Livewire bundles Alpine.js, used by the forms --}}
        @livewireStyles
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <style>
            /* Same type as the home page */
            .auth-page,
            .auth-page .lp-heading-font {
                font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, 'Inter', Roboto, sans-serif;
            }

            .auth-page .lp-heading-font {
                font-weight: 600;
                letter-spacing: -0.025em;
            }

            /* Headline of the card: three short lines, the middle one in the brand violet */
            .auth-title {
                font-size: 1.75rem;
                line-height: 1.14;
            }

            @media (min-width: 640px) {
                .auth-title { font-size: 2.125rem; }
            }

            @media (min-width: 1024px) {
                .auth-title { font-size: 2.25rem; line-height: 1.12; }
            }

            @media (min-width: 1280px) {
                .auth-title { font-size: 2.5rem; }
            }

            .auth-accent {
                background-image: linear-gradient(90deg, #ede9fe, #a78bfa 55%, #8b5cf6);
                -webkit-background-clip: text;
                background-clip: text;
                color: transparent;
            }

            /* Light streaks falling in from the top-left corner of the card */
            .auth-streaks {
                display: none;
                position: absolute;
                inset: 0;
                z-index: -1;
                overflow: hidden;
                pointer-events: none;
                border-radius: inherit;
            }

            /* Only where the card has its own background (from 640px wide) */
            @media (min-width: 640px) {
                .auth-streaks { display: block; }
            }

            .auth-streaks::before {
                content: '';
                position: absolute;
                left: -14rem;
                top: -14rem;
                width: 38rem;
                height: 30rem;
                background: radial-gradient(closest-side, rgba(139, 92, 246, 0.2), transparent);
            }

            .auth-streaks span {
                position: absolute;
                top: -14%;
                left: var(--x);
                width: var(--w);
                height: 72%;
                background: linear-gradient(180deg, rgba(237, 233, 254, var(--o)) 0%, rgba(167, 139, 250, calc(var(--o) * 0.4)) 42%, transparent 88%);
                filter: blur(var(--b, 12px));
                transform: rotate(-36deg);
                transform-origin: 50% 0;
                animation: auth-streak 9s ease-in-out var(--d, 0s) infinite;
            }

            @keyframes auth-streak {
                0%, 100% { opacity: 1; }
                50% { opacity: 0.45; }
            }

            /* Soft fade each time a block appears (page load, switching Masuk / Daftar) */
            @keyframes auth-fade {
                from { opacity: 0; translate: 0 6px; }
            }

            .auth-fade {
                animation: auth-fade 0.4s cubic-bezier(0.22, 1, 0.36, 1) both;
            }

            /* Keep the dark fields when the browser autofills them */
            .auth-page input:-webkit-autofill,
            .auth-page input:-webkit-autofill:hover,
            .auth-page input:-webkit-autofill:focus {
                -webkit-text-fill-color: #fff;
                caret-color: #fff;
                transition: background-color 600000s 0s, color 600000s 0s;
            }

            /* Short screens: tighten the phone layout so everything fits without scrolling */
            @media (max-height: 700px) and (max-width: 639px) {
                .auth-page main { padding-top: 0.75rem; padding-bottom: 0.75rem; }
                .auth-grid { gap: 1rem; }
                .auth-intro-copy { margin-top: 0.75rem; }
                .auth-title { font-size: 1.5rem; }
                .auth-lead { display: none; }
                .auth-panel { padding: 1rem; }
                .auth-panel form > :not(:last-child) { margin-block-end: 0.625rem; }
                .auth-panel input:not([type='checkbox']):not([type='hidden']) { height: 3rem; font-size: 0.875rem; }
                .auth-google,
                .auth-submit { height: 2.75rem; }
                .auth-divider { margin-top: 0.75rem; margin-bottom: 0.75rem; }
                .auth-switch { margin-top: 0.875rem; }
            }

            @media (max-height: 600px) and (max-width: 639px) {
                .auth-grid { gap: 0.75rem; }
                .auth-title { font-size: 1.125rem; }
                .auth-panel { padding: 0.75rem; }
                .auth-panel form > :not(:last-child) { margin-block-end: 0.5rem; }
                .auth-panel input:not([type='checkbox']):not([type='hidden']) { height: 2.75rem; }
                .auth-google,
                .auth-submit { height: 2.5rem; }
                .auth-divider { margin-top: 0.5rem; margin-bottom: 0.5rem; }
                .auth-switch { margin-top: 0.5rem; }
            }

            /* Short laptop screens: a little less air inside the form panel */
            @media (max-height: 700px) and (min-width: 1024px) {
                .auth-panel { padding-top: 1.5rem; padding-bottom: 1.5rem; }
                .auth-panel form > :not(:last-child) { margin-block-end: 0.75rem; }
                .auth-panel input:not([type='checkbox']):not([type='hidden']) { height: 3.25rem; }
                .auth-google,
                .auth-submit { height: 2.75rem; }
                .auth-divider { margin-top: 1rem; margin-bottom: 1rem; }
                .auth-switch { margin-top: 1.25rem; }
            }

            @media (prefers-reduced-motion: reduce) {
                .auth-streaks span,
                .auth-fade { animation: none; }
            }
        </style>
        @include('partials.theme')
    </head>
    <body class="auth-page min-h-dvh overflow-x-hidden bg-[#050508] text-white antialiased">
        <div class="relative isolate">
            <div class="pointer-events-none absolute inset-0 -z-10 overflow-hidden" aria-hidden="true">
                <div class="absolute left-1/2 top-[-14rem] h-[30rem] w-[64rem] max-w-none -translate-x-1/2 rounded-full bg-[#8247e5]/15 blur-[140px]"></div>
            </div>

            {{-- Dark / light switch in the page corner, outside the card (phones have it in the card's top row) --}}
            <div class="absolute right-4 top-4 z-10 max-sm:hidden">
                <x-theme-toggle class="border border-white/10 bg-white/[0.03] hover:border-white/20" />
            </div>

            <main class="flex min-h-dvh flex-col items-center justify-center px-4 py-4 sm:px-6 sm:py-6">
                @yield('content')
            </main>
        </div>

        @livewireScripts
    </body>
</html>
