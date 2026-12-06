@extends('layouts.admin')

@section('title', 'Pengguna')

@section('content')
    @php
        $rupiah = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');
        $count = fn ($value) => number_format((float) $value, 0, ',', '.');
        $initialOf = fn ($name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));
        $th = 'whitespace-nowrap px-4 py-3 text-xs font-medium text-zinc-500 first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
        $td = 'px-4 py-3 align-middle first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
    @endphp

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Pengguna" description="Semua akun yang mendaftar di ideora (akun admin tidak ikut dihitung).">
            <x-slot:actions>
                @include('admin.partials.search', ['action' => route('admin.users'), 'placeholder' => 'Cari nama atau email', 'search' => $search])
            </x-slot:actions>
        </x-dash.page-header>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-4">
            <x-dash.stat label="Total pengguna" :value="$summary['total']" unit="akun" icon="users" />
            <x-dash.stat label="Email terverifikasi" :value="$summary['verified']" unit="akun" icon="check" :hint="$summary['total'] ? round($summary['verified'] / $summary['total'] * 100) . '% dari semua akun' : null" />
            <x-dash.stat label="Masuk lewat Google" :value="$summary['google']" unit="akun" icon="link" />
        </div>

        <x-dash.section title="Daftar pengguna" :description="$search !== '' ? 'Hasil pencarian “' . $search . '”' : 'Terbaru di atas'" :padded="false">
            @if ($search !== '')
                <x-slot:actions>
                    <x-dash.button size="sm" variant="ghost" :href="route('admin.users')" icon="x">Hapus pencarian</x-dash.button>
                </x-slot:actions>
            @endif

            @if ($users->isEmpty())
                <div class="p-5 sm:p-6">
                    @if ($search !== '')
                        <x-dash.empty-state icon="search" title="Tidak ada yang cocok" description="Coba nama atau email lain." />
                    @else
                        <x-dash.empty-state icon="users" title="Belum ada pengguna" description="Akun yang mendaftar lewat email atau Google akan muncul di sini." />
                    @endif
                </div>
            @else
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-[840px] text-sm">
                        <thead class="border-b border-white/5">
                            <tr>
                                <th scope="col" class="{{ $th }} text-left">Pengguna</th>
                                <th scope="col" class="{{ $th }} text-left">Masuk lewat</th>
                                <th scope="col" class="{{ $th }} text-left">Status email</th>
                                <th scope="col" class="{{ $th }} text-right">Workspace</th>
                                <th scope="col" class="{{ $th }} text-right">Proyek</th>
                                <th scope="col" class="{{ $th }} text-right">Total bayar</th>
                                <th scope="col" class="{{ $th }} text-left">Bergabung</th>
                                <th scope="col" class="{{ $th }} text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.06]">
                            @foreach ($users as $member)
                                <tr class="transition-colors hover:bg-white/[0.02]">
                                    <td class="{{ $td }}">
                                        <div class="flex min-w-0 items-center gap-3">
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-white/10 bg-white/[0.04] text-xs font-semibold text-zinc-200" aria-hidden="true">{{ $initialOf($member->name) }}</span>
                                            <div class="min-w-0">
                                                <span class="block max-w-56 truncate font-medium text-white">{{ $member->name }}</span>
                                                <span class="block max-w-56 truncate text-xs text-zinc-500">{{ $member->email }}</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="{{ $td }}">
                                        <div class="flex flex-wrap gap-1">
                                            @if ($member->google_id)
                                                <x-dash.badge variant="violet">Google</x-dash.badge>
                                            @endif
                                            @if (filled($member->password))
                                                <x-dash.badge>Email</x-dash.badge>
                                            @endif
                                            @if (! $member->google_id && blank($member->password))
                                                <span class="text-xs text-zinc-500">Belum bisa masuk</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="{{ $td }}">
                                        @if ($member->hasVerifiedEmail())
                                            <x-dash.badge variant="emerald" dot>Terverifikasi</x-dash.badge>
                                        @else
                                            <div class="flex items-center gap-2">
                                                <x-dash.badge variant="amber" dot>Belum</x-dash.badge>
                                                <form action="{{ route('admin.users.verify-email', $member->id) }}" method="POST" onsubmit="return confirm('Verifikasi email {{ $member->email }} secara manual?')">
                                                    @csrf
                                                    <button type="submit" title="Verifikasi email sekarang" class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] font-medium text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 hover:bg-emerald-500/20 transition">
                                                        <x-dash.icon name="check" class="h-3 w-3" /> Verif
                                                    </button>
                                                </form>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="{{ $td }} text-right tabular-nums text-zinc-300">{{ $count($member->workspaces_count) }}</td>
                                    <td class="{{ $td }} text-right tabular-nums text-zinc-300">{{ $count($member->projects_count) }}</td>
                                    <td class="{{ $td }} whitespace-nowrap text-right tabular-nums text-zinc-200">{{ $member->paid_total ? $rupiah($member->paid_total) : '–' }}</td>
                                    <td class="{{ $td }} whitespace-nowrap text-zinc-400">{{ $member->created_at->format('d M Y') }}</td>
                                    <td class="{{ $td }} whitespace-nowrap text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            {{-- Tombol Beri Token --}}
                                            <button type="button" onclick="document.getElementById('modal-grant-{{ $member->id }}').showModal()" class="inline-flex h-8 items-center gap-1 rounded-lg border border-violet-500/20 bg-violet-500/10 px-2.5 text-xs font-medium text-violet-300 transition hover:bg-violet-500/20" title="Beri token bonus ke pengguna ini">
                                                <x-dash.icon name="gem" class="h-3.5 w-3.5" />
                                                <span>+ Token</span>
                                            </button>

                                            {{-- Modal Beri Token --}}
                                            <dialog id="modal-grant-{{ $member->id }}" class="m-auto rounded-2xl border border-white/10 bg-[#100f1b] p-6 text-white max-w-md w-full shadow-2xl backdrop:bg-black/75 backdrop:backdrop-blur-xs">
                                                <form action="{{ route('admin.users.grant-tokens', $member->id) }}" method="POST" class="space-y-4 text-left">
                                                    @csrf
                                                    <div class="flex items-center justify-between border-b border-white/5 pb-3">
                                                        <div>
                                                            <h3 class="text-base font-semibold text-white">Beri Token Bonus</h3>
                                                            <p class="text-xs text-zinc-400">Untuk {{ $member->name }} ({{ $member->email }})</p>
                                                        </div>
                                                        <button type="button" onclick="document.getElementById('modal-grant-{{ $member->id }}').close()" class="text-zinc-500 hover:text-white">
                                                            <x-dash.icon name="x" class="h-4 w-4" />
                                                        </button>
                                                    </div>

                                                    <div>
                                                        <label class="mb-1 block text-xs font-medium text-zinc-300">Jumlah Token</label>
                                                        <input type="number" name="amount" value="50" min="1" max="10000" required class="w-full rounded-lg border border-white/10 bg-white/[0.04] px-3 py-2 text-sm text-white focus:border-violet-500 focus:outline-none">
                                                    </div>

                                                    <div>
                                                        <label class="mb-1 block text-xs font-medium text-zinc-300">Alasan / Catatan (dikirim ke user)</label>
                                                        <input type="text" name="reason" placeholder="Contoh: Bonus apresiasi / kompensasi" class="w-full rounded-lg border border-white/10 bg-white/[0.04] px-3 py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500 focus:outline-none">
                                                    </div>

                                                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-white/5">
                                                        <button type="button" onclick="document.getElementById('modal-grant-{{ $member->id }}').close()" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs font-medium text-zinc-300 hover:bg-white/5">Batal</button>
                                                        <button type="submit" class="rounded-lg bg-violet-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-violet-500">Kirim Token</button>
                                                    </div>
                                                </form>
                                            </dialog>

                                            {{-- Jadikan Admin --}}
                                            <form action="{{ route('admin.users.toggle-role', $member->id) }}" method="POST" onsubmit="return confirm('Jadikan {{ $member->name }} sebagai Admin platform?')">
                                                @csrf
                                                <button type="submit" class="inline-flex h-8 items-center gap-1 rounded-lg border border-white/10 bg-white/[0.03] px-2 text-xs font-medium text-zinc-300 transition hover:bg-white/[0.08]" title="Angkat menjadi Admin">
                                                    <x-dash.icon name="shield" class="h-3.5 w-3.5" />
                                                </button>
                                            </form>

                                            {{-- Hapus Pengguna --}}
                                            <form action="{{ route('admin.users.delete', $member->id) }}" method="POST" onsubmit="return confirm('PERINGATAN: Hapus akun {{ $member->name }} beserta seluruh datanya? Tindakan ini tidak dapat dibatalkan.')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex h-8 items-center justify-center rounded-lg border border-red-500/20 bg-red-500/10 px-2 text-red-300 transition hover:bg-red-500/20" title="Hapus pengguna">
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

                {{ $users->links('admin.partials.pagination') }}
            @endif
        </x-dash.section>
    </div>
@endsection
