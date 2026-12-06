@extends('layouts.auth')

{{-- Masuk and Daftar share this page; $mode is the form the URL asked for (/login or /daftar) --}}
@php
    $registerErrors = $errors->getBag('register');
    $activeTab = $registerErrors->any() ? 'register' : ($errors->any() ? 'login' : $mode);
    // After a failed sign-up, focus the first field with an error so it is read out
    $registerFocus = collect(['name', 'email', 'password'])->first(fn ($field) => $registerErrors->has($field)) ?? 'name';
@endphp

@section('title', $activeTab === 'register' ? 'Daftar' : 'Masuk')

@section('content')
    {{-- Switching between Masuk and Daftar happens in place; the links still work as normal links --}}
    <div
        class="contents"
        x-data="{
            tab: @js($activeTab),
            go(name) {
                this.tab = name;
                history.replaceState(null, '', name === 'register' ? @js(route('register', [], false)) : @js(route('login', [], false)));
                document.title = (name === 'register' ? 'Daftar' : 'Masuk') + ' - ideora';
                // x-show reveals the form on the next frame, so focus after that
                this.$nextTick(() => requestAnimationFrame(() => {
                    const field = this.$root.querySelector(name === 'register' ? '#register-name' : '#login-email');
                    if (field) field.focus();
                }));
            },
            follow(event, name) {
                // Ctrl/Cmd/Shift-click keeps opening the page in a new tab or window
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                this.go(name);
            },
        }"
    >
        <x-auth.shell>
            <x-slot:intro>
                <div x-show="tab === 'login'" class="auth-fade" @if ($activeTab !== 'login') style="display: none;" @endif>
                    <h1 class="auth-title lp-heading-font">Selamat datang<br>kembali!</h1>
                    <p class="auth-lead mt-4 max-w-md text-[15px] leading-relaxed text-zinc-400 sm:text-base lg:text-lg">Masuk ke akun Anda dan lanjutkan mengembangkan ide menjadi produk digital yang siap diwujudkan.</p>
                </div>
                <div x-show="tab === 'register'" class="auth-fade" @if ($activeTab !== 'register') style="display: none;" @endif>
                    <h1 class="auth-title lp-heading-font text-balance">Mulai perjalanan Anda bersama Ideora.</h1>
                    <p class="auth-lead mt-4 max-w-md text-[15px] leading-relaxed text-zinc-400 sm:text-base lg:text-lg">Buat akun dan ubah ide aplikasi Anda menjadi rencana produk yang lebih terarah.</p>
                </div>
            </x-slot:intro>

            @if (session('status'))
                <div role="status" class="mb-5 flex items-start gap-2.5 rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-3.5 py-3 text-sm leading-relaxed text-emerald-200">
                    <x-dash.icon name="check" class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{{ session('status') }}</span>
                </div>
            @endif
            @if (session('error'))
                <div role="alert" class="mb-5 flex items-start gap-2.5 rounded-xl border border-red-500/25 bg-red-500/10 px-3.5 py-3 text-sm leading-relaxed text-red-200">
                    <x-dash.icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            {{-- Google works for both: it signs in, or creates the account the first time --}}
            <a
                href="{{ url('/auth/google/redirect') }}"
                x-data="{ going: false }"
                x-on:click="if (! ($event.ctrlKey || $event.metaKey || $event.shiftKey || $event.altKey)) going = true"
                x-on:pageshow.window="going = false"
                class="auth-google flex h-12 w-full items-center justify-center gap-3 rounded-xl border border-white/10 bg-white/[0.04] text-[15px] font-semibold text-white transition hover:border-white/20 hover:bg-white/[0.08]"
            >
                <svg class="h-[18px] w-[18px] shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                    <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                    <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                    <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l3.66-2.85z"/>
                    <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                </svg>
                <span x-text="going ? 'Mengarahkan ke Google…' : 'Lanjutkan dengan Google'">Lanjutkan dengan Google</span>
            </a>

            <div class="auth-divider my-6 flex items-center gap-3 text-xs text-zinc-400" aria-hidden="true">
                <span class="h-px flex-1 bg-white/10"></span>
                atau dengan email
                <span class="h-px flex-1 bg-white/10"></span>
            </div>

            {{-- MASUK --}}
            <form
                id="panel-login"
                method="POST"
                action="{{ route('login.store') }}"
                aria-label="Masuk"
                x-show="tab === 'login'"
                @if ($activeTab !== 'login') style="display: none;" @endif
                x-data="{ busy: false }"
                x-on:submit="busy = true"
                x-on:pageshow.window="busy = false"
                class="auth-fade space-y-4"
            >
                @csrf
                <x-auth.input
                    id="login-email"
                    icon="mail"
                    name="email"
                    type="email"
                    label="Email"
                    :error="$errors->first('email')"
                    :value="old('email')"
                    autocomplete="email"
                    maxlength="255"
                    required
                    :autofocus="$activeTab === 'login'"
                />
                <x-auth.input
                    id="login-password"
                    icon="lock"
                    name="password"
                    type="password"
                    label="Kata sandi"
                    :error="$errors->first('password')"
                    autocomplete="current-password"
                    maxlength="255"
                    required
                />

                <div class="flex items-center justify-between gap-3">
                    <label class="flex w-fit cursor-pointer items-center gap-2.5 text-sm text-zinc-300">
                        <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="h-4 w-4 rounded border-white/20 bg-white/[0.03] accent-violet-500">
                        Ingat saya
                    </label>
                    <a href="{{ route('password.request') }}" class="rounded text-sm font-medium text-violet-300 transition hover:text-violet-200">Lupa kata sandi?</a>
                </div>

                <x-auth.submit class="mt-2" busy-label="Memproses…">Masuk</x-auth.submit>
            </form>

            {{-- DAFTAR --}}
            <form
                id="panel-register"
                method="POST"
                action="{{ route('register.store') }}"
                aria-label="Daftar"
                x-show="tab === 'register'"
                @if ($activeTab !== 'register') style="display: none;" @endif
                x-data="{ busy: false, pw: '', pw2: '' }"
                x-on:submit="busy = true"
                x-on:pageshow.window="busy = false"
                class="auth-fade space-y-4"
            >
                @csrf
                <x-auth.input
                    id="register-name"
                    icon="user"
                    name="name"
                    label="Nama lengkap"
                    :error="$registerErrors->first('name')"
                    :value="old('name')"
                    autocomplete="name"
                    maxlength="255"
                    required
                    :autofocus="$activeTab === 'register' && $registerFocus === 'name'"
                />
                <x-auth.input
                    id="register-email"
                    icon="mail"
                    name="email"
                    type="email"
                    label="Email"
                    :error="$registerErrors->first('email')"
                    :value="old('email')"
                    autocomplete="email"
                    maxlength="255"
                    required
                    :autofocus="$activeTab === 'register' && $registerFocus === 'email'"
                />
                <x-auth.input
                    id="register-password"
                    icon="lock"
                    name="password"
                    type="password"
                    label="Kata sandi"
                    :error="$registerErrors->first('password')"
                    described-by="register-password-rule"
                    autocomplete="new-password"
                    minlength="8"
                    maxlength="255"
                    required
                    x-model="pw"
                    :autofocus="$activeTab === 'register' && $registerFocus === 'password'"
                >
                    <x-slot:below>
                        <x-auth.rule id="register-password-rule" show="pw.length > 0" ok="pw.length >= 8">Minimal 8 karakter</x-auth.rule>
                    </x-slot:below>
                </x-auth.input>
                <x-auth.input
                    id="register-password-confirmation"
                    icon="lock"
                    name="password_confirmation"
                    type="password"
                    label="Ulangi kata sandi"
                    reveal-label="ulangan kata sandi"
                    described-by="register-password-confirmation-rule"
                    autocomplete="new-password"
                    maxlength="255"
                    required
                    x-model="pw2"
                >
                    <x-slot:below>
                        <x-auth.rule id="register-password-confirmation-rule" show="pw2.length > 0" ok="pw2.length > 0 && pw === pw2">Kedua kata sandi sama</x-auth.rule>
                    </x-slot:below>
                </x-auth.input>

                <x-auth.submit class="mt-2" busy-label="Membuat akun…">Buat akun</x-auth.submit>
            </form>

            <p class="auth-switch mt-7 text-center text-sm text-zinc-400">
                <span x-show="tab === 'login'" class="auth-fade" @if ($activeTab !== 'login') style="display: none;" @endif>
                    Belum punya akun?
                    <a href="{{ route('register') }}" x-on:click="follow($event, 'register')" class="rounded font-semibold text-violet-300 transition hover:text-violet-200">Daftar di sini</a>
                </span>
                <span x-show="tab === 'register'" class="auth-fade" @if ($activeTab !== 'register') style="display: none;" @endif>
                    Sudah punya akun?
                    <a href="{{ route('login') }}" x-on:click="follow($event, 'login')" class="rounded font-semibold text-violet-300 transition hover:text-violet-200">Masuk di sini</a>
                </span>
            </p>
        </x-auth.shell>
    </div>
@endsection
