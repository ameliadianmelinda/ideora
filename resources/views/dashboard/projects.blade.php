@extends('layouts.dashboard', ['activeId' => 'projects'])

@section('title', 'Proyek')
@section('page_title', 'Proyek')

@section('content')
    <div class="lp-body mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6">
        <x-dash.page-header title="Proyek" description="Cari dan buka semua proyek kamu.">
            <x-slot:actions>
                <x-dash.button variant="primary" href="/dashboard/new" icon="plus" wire:navigate>Proyek baru</x-dash.button>
            </x-slot:actions>
        </x-dash.page-header>

        @include('dashboard.partials.project-list', ['title' => 'Daftar proyek', 'delay' => '0s'])
    </div>
@endsection
