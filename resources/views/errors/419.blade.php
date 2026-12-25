<!DOCTYPE html>
<html lang="id" class="bg-zinc-950 [color-scheme:dark]">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>Halaman Kedaluwarsa (419) - ideora</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link rel="preconnect" href="https://cdn.fontshare.com" crossorigin>
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700" rel="stylesheet" />
        <link href="https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700&display=swap" rel="stylesheet" />
        <link rel="icon" type="image/png" href="{{ asset('assets/icon-images/ideora-icon.png') }}">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @include('partials.theme')
    </head>
    {{-- Shown when a form is sent with an expired security token, e.g. the sign-in page was left open for hours --}}
    <body class="lp-body relative flex min-h-dvh items-center justify-center bg-zinc-950 p-6 text-white antialiased">
        {{-- Fixed and clipped, so the glow never makes the page wider than the screen --}}
        <div class="pointer-events-none fixed inset-0 overflow-hidden" aria-hidden="true">
            <div class="absolute -right-16 -top-16 h-96 w-96 rounded-full bg-violet-600/10 blur-3xl"></div>
        </div>

        <main class="relative w-full max-w-md text-center">
            <a href="/" class="mx-auto flex w-fit items-center gap-2.5">
                <img src="{{ asset('assets/icon-images/ideora.png') }}" alt="ideora" class="-my-5 -ml-7 -mr-8 h-[76px] w-auto max-w-none">
            </a>

            <div class="mt-8 rounded-2xl border border-white/10 bg-white/[0.02] p-8">
                <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl border border-amber-500/25 bg-amber-500/10 text-amber-300">
                    <x-dash.icon name="alert" class="h-6 w-6" />
                </span>
                <h1 class="lp-heading-font mt-5 text-2xl font-semibold tracking-tight">Halamannya sudah kedaluwarsa</h1>
                <p class="mx-auto mt-2 max-w-xs text-sm leading-relaxed text-zinc-400">
                    Halaman ini terlalu lama dibiarkan terbuka. Muat ulang halamannya, lalu coba lagi.
                </p>
            </div>

            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : '/' }}" class="mt-6 inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-violet-600 px-5 text-sm font-semibold text-white transition hover:bg-violet-500">
                <x-dash.icon name="arrow-left" class="h-4 w-4" />
                Kembali
            </a>
        </main>
    </body>
</html>
