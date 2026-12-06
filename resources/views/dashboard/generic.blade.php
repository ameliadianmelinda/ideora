@extends('layouts.dashboard', ['activeId' => $activeId])

@php
    // Routes pass English titles; show them in Indonesian where a translation exists
    $pageTitle = ['Settings' => 'Pengaturan'][$title] ?? $title;
    // Settings already work in the layout's settings modal, so this page points there
    $isSettings = $activeId === 'settings';
@endphp

@section('title', $pageTitle)
@section('page_title', $pageTitle)

@section('content')
    <div class="lp-body mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6">
        <x-dash.page-header :title="$pageTitle" :description="$isSettings ? 'Kelola akun ideora kamu.' : null">
            @unless ($isSettings)
                <x-slot:actions>
                    <x-dash.badge variant="violet" dot>Segera hadir</x-dash.badge>
                </x-slot:actions>
            @endunless
        </x-dash.page-header>

        <x-dash.section style="--d: .08s">
            <div class="flex flex-col items-center gap-5 py-6 text-center sm:py-10">
                <span class="flex h-12 w-12 items-center justify-center rounded-2xl border border-violet-500/25 bg-violet-500/10 text-violet-300">
                    <x-dash.icon :name="$isSettings ? 'settings' : 'clock'" class="h-5 w-5" />
                </span>

                <div class="max-w-md">
                    @if ($isSettings)
                        <h2 class="lp-heading-font text-lg font-medium text-white">Pengaturan ada di jendela tersendiri</h2>
                        <p class="mt-1.5 text-sm leading-relaxed text-zinc-400">Ubah nama profil dan preferensi akun kamu di sana. Kamu juga bisa membukanya kapan saja dari sidebar.</p>
                    @else
                        <h2 class="lp-heading-font text-lg font-medium text-white">Halaman ini sedang disiapkan</h2>
                        <p class="mt-1.5 text-sm leading-relaxed text-zinc-400">Sambil menunggu, kamu bisa kembali ke beranda dan lanjut mengelola proyekmu.</p>
                    @endif
                </div>

                <div class="flex flex-wrap items-center justify-center gap-2">
                    @if ($isSettings)
                        <x-dash.button variant="primary" icon="settings" aria-haspopup="dialog" x-on:click="settingsModalOpen = true">Buka pengaturan</x-dash.button>
                    @else
                        <x-dash.button variant="primary" href="/dashboard" icon="arrow-left" wire:navigate>Kembali ke beranda</x-dash.button>
                    @endif
                </div>
            </div>
        </x-dash.section>
    </div>
@endsection
