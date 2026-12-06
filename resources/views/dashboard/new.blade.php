@extends('layouts.dashboard', ['activeId' => 'home'])

@section('title', 'Proyek baru')
@section('page_title', 'Proyek baru')

@section('content')
    <div class="lp-body mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6">
        <x-dash.page-header
            title="Buat proyek baru"
            description="Ceritakan ide aplikasimu dalam 3 langkah singkat, lalu AI menyusun PRD, tech stack, roadmap, dan skema database-nya."
        />

        {{-- Wizard: app idea, tech stack, optional details, then generate --}}
        <livewire:create-project />
    </div>
@endsection
