@extends('layouts.dashboard', ['activeId' => 'home'])

@section('title', 'Beranda')
@section('page_title', 'Beranda')

@section('content')
    @php
        $user = auth()->user();
        $currentWorkspace = $user->currentWorkspace;

        // Greet with the first word of the name that contains letters ("3103_ AMELIA DIAN" -> "Amelia")
        $firstName = \Illuminate\Support\Str::of($user->name)->replaceMatches('/^[^\pL]+/u', '')->trim()->before(' ')->lower()->title()->value();
    @endphp

    <div class="lp-body relative isolate mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6">
        {{-- Very subtle ambient light behind the greeting --}}
        <div class="pointer-events-none absolute inset-x-0 -top-10 -z-10 h-80 overflow-hidden" aria-hidden="true">
            <div class="lp-aurora absolute -top-28 left-1/3 h-80 w-[44rem] max-w-none -translate-x-1/2 rounded-full"></div>
        </div>

        <x-dash.page-header description="Kelola proyek aplikasi dan token AI kamu dalam satu tempat.">
            <x-slot:heading>
                <span class="lp-heading">Selamat datang kembali,</span>
                <span class="whitespace-nowrap"><span class="text-white">{{ $firstName ?: 'kamu' }}</span> <span aria-hidden="true">👋</span></span>
            </x-slot:heading>
            <x-slot:actions>
                <x-dash.button variant="primary" href="/dashboard/new" icon="plus" wire:navigate>Proyek baru</x-dash.button>
            </x-slot:actions>
        </x-dash.page-header>

        {{-- Members only show from lg up: below that the grid stays a tidy 2-up, and the count lives in Kelola workspace > Anggota --}}
        <section class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3" aria-label="Ringkasan">
            <x-dash.stat label="Total proyek" :value="$projects->count()" unit="proyek" hint="Semua workspace" icon="folder" style="--d: 0s" />
            <x-dash.stat label="Saldo token" :value="$currentWorkspace->tokens_balance ?? 0" unit="token" icon="gem" href="/dashboard/pricing" link-label="Top up" style="--d: .06s" />
            <x-dash.stat label="Anggota workspace" :value="$currentWorkspace ? $currentWorkspace->members()->count() : 0" unit="orang" :hint="$currentWorkspace ? 'Di workspace aktif' : 'Belum ada workspace'" icon="users" class="hidden lg:block" style="--d: .12s" />
        </section>

        @include('dashboard.partials.project-list', ['title' => 'Proyek aktif', 'delay' => '.18s'])
    </div>
@endsection
