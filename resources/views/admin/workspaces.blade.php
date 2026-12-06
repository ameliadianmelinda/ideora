@extends('layouts.admin')

@section('title', 'Workspace')

@section('content')
    @php
        $rupiah = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');
        $count = fn ($value) => number_format((float) $value, 0, ',', '.');
        $th = 'whitespace-nowrap px-4 py-3 text-xs font-medium text-zinc-500 first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
        $td = 'px-4 py-3 align-middle first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
    @endphp

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Workspace" description="Semua workspace beserta pemilik, anggota, dan saldo tokennya.">
            <x-slot:actions>
                @include('admin.partials.search', ['action' => route('admin.workspaces'), 'placeholder' => 'Cari workspace atau pemilik', 'search' => $search])
            </x-slot:actions>
        </x-dash.page-header>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4">
            <x-dash.stat label="Total workspace" :value="$summary['total']" unit="workspace" icon="layers" />
            <x-dash.stat label="Saldo token" :value="$summary['tokens_balance']" unit="token" icon="gem" hint="Total di semua workspace" />
        </div>

        <x-dash.section title="Daftar workspace" :description="$search !== '' ? 'Hasil pencarian “' . $search . '”' : 'Terbaru di atas'" :padded="false">
            @if ($search !== '')
                <x-slot:actions>
                    <x-dash.button size="sm" variant="ghost" :href="route('admin.workspaces')" icon="x">Hapus pencarian</x-dash.button>
                </x-slot:actions>
            @endif

            @if ($workspaces->isEmpty())
                <div class="p-5 sm:p-6">
                    @if ($search !== '')
                        <x-dash.empty-state icon="search" title="Tidak ada yang cocok" description="Coba nama workspace, nama pemilik, atau email lain." />
                    @else
                        <x-dash.empty-state icon="layers" title="Belum ada workspace" description="Workspace dibuat otomatis saat pengguna pertama kali membuka dashboard." />
                    @endif
                </div>
            @else
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-[800px] text-sm">
                        <thead class="border-b border-white/5">
                            <tr>
                                <th scope="col" class="{{ $th }} text-left">Workspace</th>
                                <th scope="col" class="{{ $th }} text-left">Pemilik</th>
                                <th scope="col" class="{{ $th }} text-right">Anggota</th>
                                <th scope="col" class="{{ $th }} text-right">Proyek</th>
                                <th scope="col" class="{{ $th }} text-right">Saldo token</th>
                                <th scope="col" class="{{ $th }} text-right">Total top up</th>
                                <th scope="col" class="{{ $th }} text-left">Dibuat</th>
                                <th scope="col" class="{{ $th }} text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.06]">
                            @foreach ($workspaces as $workspace)
                                <tr class="transition-colors hover:bg-white/[0.02]">
                                    <td class="{{ $td }}">
                                        <span class="block max-w-56 truncate font-medium text-white">{{ $workspace->name }}</span>
                                    </td>
                                    <td class="{{ $td }}">
                                        <span class="block max-w-56 truncate text-zinc-200">{{ $workspace->owner->name ?? 'Pengguna dihapus' }}</span>
                                        <span class="block max-w-56 truncate text-xs text-zinc-500">{{ $workspace->owner->email ?? '' }}</span>
                                    </td>
                                    <td class="{{ $td }} text-right tabular-nums text-zinc-300">{{ $count($workspace->members_count) }}</td>
                                    <td class="{{ $td }} text-right tabular-nums text-zinc-300">{{ $count($workspace->projects_count) }}</td>
                                    <td class="{{ $td }} whitespace-nowrap text-right font-medium tabular-nums text-emerald-300">{{ $count($workspace->tokens_balance) }}</td>
                                    <td class="{{ $td }} whitespace-nowrap text-right tabular-nums text-zinc-200">{{ $workspace->paid_total ? $rupiah($workspace->paid_total) : '–' }}</td>
                                    <td class="{{ $td }} whitespace-nowrap text-zinc-400">{{ $workspace->created_at->format('d M Y') }}</td>
                                    <td class="{{ $td }} whitespace-nowrap text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            {{-- Tombol Sesuaikan Token --}}
                                            <button type="button" onclick="document.getElementById('modal-workspace-{{ $workspace->id }}').showModal()" class="inline-flex h-8 items-center gap-1 rounded-lg border border-violet-500/20 bg-violet-500/10 px-2.5 text-xs font-medium text-violet-300 transition hover:bg-violet-500/20" title="Sesuaikan saldo token workspace">
                                                <x-dash.icon name="gem" class="h-3.5 w-3.5" />
                                                <span>Ubah Token</span>
                                            </button>

                                            {{-- Modal Ubah Token --}}
                                            <dialog id="modal-workspace-{{ $workspace->id }}" class="m-auto rounded-2xl border border-white/10 bg-[#100f1b] p-6 text-white max-w-md w-full shadow-2xl backdrop:bg-black/75 backdrop:backdrop-blur-xs">
                                                <form action="{{ route('admin.workspaces.adjust-tokens', $workspace->id) }}" method="POST" class="space-y-4 text-left">
                                                    @csrf
                                                    <div class="flex items-center justify-between border-b border-white/5 pb-3">
                                                        <div>
                                                            <h3 class="text-base font-semibold text-white">Sesuaikan Saldo Token</h3>
                                                            <p class="text-xs text-zinc-400">{{ $workspace->name }} (Saat ini: {{ $workspace->tokens_balance }} Token)</p>
                                                        </div>
                                                        <button type="button" onclick="document.getElementById('modal-workspace-{{ $workspace->id }}').close()" class="text-zinc-500 hover:text-white">
                                                            <x-dash.icon name="x" class="h-4 w-4" />
                                                        </button>
                                                    </div>

                                                    <div>
                                                        <label class="mb-1 block text-xs font-medium text-zinc-300">Aksi</label>
                                                        <select name="action" class="w-full rounded-lg border border-white/10 bg-white/[0.04] px-3 py-2 text-sm text-white focus:border-violet-500 focus:outline-none">
                                                            <option value="add" class="bg-zinc-900 text-white">Tambah ke saldo (+)</option>
                                                            <option value="set" class="bg-zinc-900 text-white">Tetapkan total saldo baru (=)</option>
                                                        </select>
                                                    </div>

                                                    <div>
                                                        <label class="mb-1 block text-xs font-medium text-zinc-300">Jumlah Token</label>
                                                        <input type="number" name="tokens" value="50" min="0" max="100000" required class="w-full rounded-lg border border-white/10 bg-white/[0.04] px-3 py-2 text-sm text-white focus:border-violet-500 focus:outline-none">
                                                    </div>

                                                    <div>
                                                        <label class="mb-1 block text-xs font-medium text-zinc-300">Alasan Penyesuaian</label>
                                                        <input type="text" name="reason" placeholder="Contoh: Koreksi transaksi / bonus event" class="w-full rounded-lg border border-white/10 bg-white/[0.04] px-3 py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500 focus:outline-none">
                                                    </div>

                                                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-white/5">
                                                        <button type="button" onclick="document.getElementById('modal-workspace-{{ $workspace->id }}').close()" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-white/5">Batal</button>
                                                        <button type="submit" class="rounded-lg bg-violet-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-violet-500">Simpan Perubahan</button>
                                                    </div>
                                                </form>
                                            </dialog>

                                            {{-- Hapus Workspace --}}
                                            <form action="{{ route('admin.workspaces.delete', $workspace->id) }}" method="POST" onsubmit="return confirm('PERINGATAN: Hapus workspace \'{{ $workspace->name }}\' beserta proyek di dalamnya? Tindakan ini tidak dapat dibatalkan.')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex h-8 items-center justify-center rounded-lg border border-red-500/20 bg-red-500/10 px-2 text-red-300 transition hover:bg-red-500/20" title="Hapus workspace">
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

                {{ $workspaces->links('admin.partials.pagination') }}
            @endif
        </x-dash.section>
    </div>
@endsection
