@extends('layouts.auth')

@section('title', 'Lupa kata sandi')

@section('content')
    <x-auth.shell>
        <x-slot:intro>
            <h1 class="auth-title lp-heading-font auth-fade">
                Lupa kata sandi?<br>
                <span class="auth-accent">Atur ulang sekarang</span><br>
                lewat email akunmu.
            </h1>
        </x-slot:intro>

        <div class="auth-fade">
            <p class="text-sm leading-relaxed text-zinc-400">Masukkan email akunmu, lalu kami kirimkan tautan untuk membuat kata sandi baru. Akun yang dibuat dengan Google juga bisa membuat kata sandi dari sini.</p>

            @if (session('status'))
                <div role="status" class="mt-4 flex items-start gap-2.5 rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-3.5 py-3 text-sm leading-relaxed text-emerald-200">
                    <x-dash.icon name="mail" class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('password.email') }}" x-data="{ busy: false }" x-on:submit="busy = true; $refs.theme.value = document.documentElement.dataset.theme" x-on:pageshow.window="busy = false" class="mt-6 space-y-4">
                @csrf
                {{-- Goes into the emailed link, so the next page opens in the same theme --}}
                <input type="hidden" name="theme" x-ref="theme">
                <x-auth.input
                    id="forgot-email"
                    icon="mail"
                    name="email"
                    type="email"
                    label="Email"
                    :error="$errors->first('email')"
                    :value="old('email')"
                    autocomplete="email"
                    maxlength="255"
                    required
                    autofocus
                />

                <x-auth.submit class="mt-2" busy-label="Mengirim…">Kirim tautan</x-auth.submit>
            </form>

            <p class="auth-switch mt-7 text-center text-sm text-zinc-400">
                Ingat kata sandimu?
                <a href="{{ route('login') }}" class="rounded font-semibold text-violet-300 transition hover:text-violet-200">Masuk di sini</a>
            </p>
        </div>
    </x-auth.shell>
@endsection
