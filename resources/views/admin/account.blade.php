@extends('layouts.admin')

@section('title', 'Pengaturan')

@section('content')
    @php
        $admin = auth()->user();
    @endphp

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Pengaturan" description="Informasi akun yang dipakai untuk masuk ke panel ini." />

        <x-dash.section title="Informasi akun">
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
    </div>
@endsection
