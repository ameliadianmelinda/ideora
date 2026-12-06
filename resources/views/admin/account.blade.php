@extends('layouts.admin')

@section('title', 'Akun admin')

@section('content')
    @php
        $admin = auth()->user();
        $passwordErrors = ($errors ?? new \Illuminate\Support\ViewErrorBag)->getBag('password');
        $label = 'mb-1.5 block text-xs font-medium text-zinc-300';
        $input = 'w-full rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20';
    @endphp

    <div class="mx-auto flex w-full max-w-2xl flex-col gap-6 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Akun admin" description="Email dan kata sandi khusus untuk masuk ke panel ini." />

        <x-dash.section title="Data akun">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div class="min-w-0">
                    <dt class="text-xs text-zinc-400">Nama</dt>
                    <dd class="mt-1 truncate font-medium text-white">{{ $admin->name }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs text-zinc-400">Email untuk masuk</dt>
                    <dd class="mt-1 truncate font-medium text-white">{{ $admin->email }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-zinc-400">Peran</dt>
                    <dd class="mt-1"><x-dash.badge variant="violet" dot>Admin</x-dash.badge></dd>
                </div>
            </dl>
        </x-dash.section>

        <x-dash.section title="Ubah kata sandi" description="Setelah diubah, perangkat lain yang masih masuk ke akun ini akan dikeluarkan.">
            <form action="{{ route('admin.password') }}" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                {{-- Lets password managers save the new password for the right account --}}
                <input type="email" value="{{ $admin->email }}" autocomplete="username" readonly hidden>

                <div>
                    <label for="admin-current-password" class="{{ $label }}">Kata sandi saat ini</label>
                    <input id="admin-current-password" type="password" name="current_password" required maxlength="255" autocomplete="current-password" @if ($passwordErrors->has('current_password')) aria-invalid="true" aria-describedby="admin-current-password-error" autofocus @endif class="{{ $input }}">
                    @error('current_password', 'password')
                        <p id="admin-current-password-error" class="mt-1 text-xs text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="admin-new-password" class="{{ $label }}">Kata sandi baru</label>
                    <input id="admin-new-password" type="password" name="password" required minlength="8" maxlength="255" autocomplete="new-password" aria-describedby="admin-new-password-help{{ $passwordErrors->has('password') ? ' admin-new-password-error' : '' }}" @if ($passwordErrors->has('password')) aria-invalid="true" @endif class="{{ $input }}">
                    <p id="admin-new-password-help" class="mt-1 text-xs text-zinc-400">Minimal 8 karakter.</p>
                    @error('password', 'password')
                        <p id="admin-new-password-error" class="mt-1 text-xs text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="admin-confirm-password" class="{{ $label }}">Ulangi kata sandi baru</label>
                    <input id="admin-confirm-password" type="password" name="password_confirmation" required maxlength="255" autocomplete="new-password" class="{{ $input }}">
                </div>
                <div class="flex justify-end pt-1">
                    <x-dash.button type="submit" variant="primary" icon="lock">Simpan kata sandi</x-dash.button>
                </div>
            </form>
        </x-dash.section>
    </div>
@endsection
