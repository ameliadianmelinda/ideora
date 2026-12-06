@extends('layouts.auth')

@section('title', 'Buat kata sandi baru')

@section('content')
    <x-auth.shell>
        <x-slot:intro>
            <h1 class="auth-title lp-heading-font auth-fade">
                Satu langkah lagi!<br>
                <span class="auth-accent">Buat kata sandi baru</span><br>
                lalu masuk kembali.
            </h1>
        </x-slot:intro>

        <div class="auth-fade">
            <p class="text-sm leading-relaxed text-zinc-400">Setelah disimpan, kamu bisa masuk dengan email dan kata sandi baru ini.</p>

            <form method="POST" action="{{ route('password.update') }}" x-data="{ busy: false, pw: '', pw2: '' }" x-on:submit="busy = true" x-on:pageshow.window="busy = false" class="mt-6 space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <x-auth.input
                    id="reset-email"
                    icon="mail"
                    name="email"
                    type="email"
                    label="Email"
                    :error="$errors->first('email') ?: $errors->first('token')"
                    :value="old('email', $email)"
                    autocomplete="email"
                    maxlength="255"
                    required
                    :autofocus="$errors->has('email') || $errors->has('token')"
                />
                <x-auth.input
                    id="reset-password"
                    icon="lock"
                    name="password"
                    type="password"
                    label="Kata sandi baru"
                    reveal-label="kata sandi baru"
                    :error="$errors->first('password')"
                    described-by="reset-password-rule"
                    autocomplete="new-password"
                    minlength="8"
                    maxlength="255"
                    required
                    x-model="pw"
                    :autofocus="! ($errors->has('email') || $errors->has('token'))"
                >
                    <x-slot:below>
                        <x-auth.rule id="reset-password-rule" show="pw.length > 0" ok="pw.length >= 8">Minimal 8 karakter</x-auth.rule>
                    </x-slot:below>
                </x-auth.input>
                <x-auth.input
                    id="reset-password-confirmation"
                    icon="lock"
                    name="password_confirmation"
                    type="password"
                    label="Ulangi kata sandi"
                    reveal-label="ulangan kata sandi baru"
                    described-by="reset-password-confirmation-rule"
                    autocomplete="new-password"
                    maxlength="255"
                    required
                    x-model="pw2"
                >
                    <x-slot:below>
                        <x-auth.rule id="reset-password-confirmation-rule" show="pw2.length > 0" ok="pw2.length > 0 && pw === pw2">Kedua kata sandi sama</x-auth.rule>
                    </x-slot:below>
                </x-auth.input>

                <x-auth.submit class="mt-2" busy-label="Menyimpan…">Simpan kata sandi</x-auth.submit>
            </form>

            <p class="auth-switch mt-7 text-center text-sm text-zinc-400">
                @if ($errors->has('email') || $errors->has('token'))
                    {{-- The error asks for a new link, so offer it right here --}}
                    Tautannya kedaluwarsa?
                    <a href="{{ route('password.request') }}" class="rounded font-semibold text-violet-300 transition hover:text-violet-200">Minta tautan baru</a>
                @else
                    Ingat kata sandi lamamu?
                    <a href="{{ route('login') }}" class="rounded font-semibold text-violet-300 transition hover:text-violet-200">Masuk di sini</a>
                @endif
            </p>
        </div>
    </x-auth.shell>
@endsection
