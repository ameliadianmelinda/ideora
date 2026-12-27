@extends('layouts.admin')

@section('title', 'Proyek')

@section('content')
    @php
        $count = fn ($value) => number_format((float) $value, 0, ',', '.');
        $platforms = ['web' => 'Web', 'mobile' => 'Mobile'];
        $th = 'whitespace-nowrap px-4 py-3 text-xs font-medium text-zinc-500 first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
        $td = 'px-4 py-3 align-middle first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
    @endphp

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Proyek" description="Semua proyek yang dibuat pengguna, dari semua workspace.">
            <x-slot:actions>
                @include('admin.partials.search', ['action' => route('admin.projects'), 'placeholder' => 'Cari judul atau pembuat', 'search' => $search])
            </x-slot:actions>
        </x-dash.page-header>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-4">
            <x-dash.stat label="Total proyek" :value="$summary['total']" unit="proyek" icon="folder" />
            <x-dash.stat label="7 hari terakhir" :value="$summary['week']" unit="proyek" icon="calendar" />
            <x-dash.stat label="Sudah generate UI" :value="$summary['with_ui']" unit="proyek" icon="monitor" />
        </div>

        <x-dash.section title="Daftar proyek" :description="$search !== '' ? 'Hasil pencarian “' . $search . '”' : 'Terbaru di atas'" :padded="false">
            @if ($search !== '')
                <x-slot:actions>
                    <x-dash.button size="sm" variant="ghost" :href="route('admin.projects')" icon="x">Hapus pencarian</x-dash.button>
                </x-slot:actions>
            @endif

            @if ($projects->isEmpty())
                <div class="p-5 sm:p-6">
                    @if ($search !== '')
                        <x-dash.empty-state icon="search" title="Tidak ada yang cocok" description="Coba judul proyek, nama pembuat, atau email lain." />
                    @else
                        <x-dash.empty-state icon="folder" title="Belum ada proyek" description="Proyek yang dibuat pengguna akan muncul di sini." />
                    @endif
                </div>
            @else
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-[820px] text-sm">
                        <thead class="border-b border-white/5">
                            <tr>
                                <th scope="col" class="{{ $th }} text-left">Proyek</th>
                                <th scope="col" class="{{ $th }} text-left">Pembuat</th>
                                <th scope="col" class="{{ $th }} text-left">Workspace</th>
                                <th scope="col" class="{{ $th }} text-left">Tampilan UI</th>
                                <th scope="col" class="{{ $th }} text-left">Dibuat</th>
                                <th scope="col" class="{{ $th }} text-right"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.06]">
                            @foreach ($projects as $project)
                                <tr class="transition-colors hover:bg-white/[0.02]">
                                    <td class="{{ $td }}">
                                        <span class="block max-w-64 truncate font-medium text-white">{{ $project->title }}</span>
                                        <span class="block max-w-64 truncate text-xs text-zinc-500">{{ $project->description }}</span>
                                    </td>
                                    <td class="{{ $td }}">
                                        <span class="block max-w-48 truncate text-zinc-200">{{ $project->user->name ?? 'Pengguna dihapus' }}</span>
                                        <span class="block max-w-48 truncate text-xs text-zinc-500">{{ $project->user->email ?? '' }}</span>
                                    </td>
                                    <td class="{{ $td }}">
                                        <span class="block max-w-40 truncate text-zinc-300">{{ $project->workspace->name ?? '–' }}</span>
                                    </td>
                                    <td class="{{ $td }}">
                                        @if ($project->screens_count > 0)
                                            <x-dash.badge variant="violet">{{ $platforms[$project->ui_platform] ?? 'UI' }} · {{ $count($project->screens_count) }} layar</x-dash.badge>
                                        @else
                                            <span class="text-xs text-zinc-500">Belum ada</span>
                                        @endif
                                    </td>
                                    <td class="{{ $td }} whitespace-nowrap text-zinc-400">{{ $project->created_at->format('d M Y') }}</td>
                                    <td class="{{ $td }} text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <x-dash.button size="sm" variant="ghost" :href="route('projects.share', $project->slug)" icon="external" target="_blank" rel="noopener">PRD</x-dash.button>
                                            <form action="{{ route('admin.projects.delete', $project->id) }}" method="POST" data-confirm="Hapus proyek '{{ $project->title }}'? Tindakan ini tidak dapat dibatalkan." onsubmit="return confirm(this.dataset.confirm)">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex h-8 items-center justify-center rounded-lg border border-red-500/20 bg-red-500/10 px-2 text-red-300 transition hover:bg-red-500/20" title="Hapus proyek">
                                                    <x-dash.icon name="trash" class="h-3.5 w-3.5" />
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $projects->links('admin.partials.pagination') }}
            @endif
        </x-dash.section>
    </div>
@endsection
