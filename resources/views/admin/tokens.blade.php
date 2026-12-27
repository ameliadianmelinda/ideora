@extends('layouts.admin')

@section('title', 'Kelola token')

@section('content')
    @php
        $count = fn ($value) => number_format((float) $value, 0, ',', '.');
        $signed = fn ($value) => ($value > 0 ? '+' : ($value < 0 ? '−' : '')) . $count(abs($value));
        $isHistory = $tab === 'riwayat';
        $filtered = $search !== '' || ($isHistory && $period !== 'all');

        $types = [
            'generation' => ['Generate proyek', 'violet'],
            'modification' => ['Ubah dengan AI', 'violet'],
            'ui_generation' => ['Generate tampilan', 'violet'],
            'refund' => ['Token dikembalikan', 'emerald'],
            'bonus' => ['Bonus', 'emerald'],
            'top_up' => ['Top up', 'emerald'],
            'adjustment' => ['Penyesuaian admin', 'amber'],
        ];
        // Older admin changes were stored as 'bonus' or 'generation': recognise them by their description
        $typeOf = fn ($transaction) => \Illuminate\Support\Str::startsWith($transaction->description, ['Penyesuaian Admin:', 'Bonus Admin:'])
            ? $types['adjustment']
            : ($types[$transaction->type] ?? ['Aktivitas lain', 'neutral']);

        $tabs = ['riwayat' => 'Riwayat transaksi', 'saldo' => 'Saldo workspace'];
        $tabUrl = fn ($key) => route('admin.tokens', array_filter(['tab' => $key === 'saldo' ? 'saldo' : null, 'q' => $search !== '' ? $search : null]));
        $periods = ['all' => 'Semua waktu', '7' => '7 hari terakhir', '30' => '30 hari terakhir', '90' => '90 hari terakhir'];
        $tabBtn = 'inline-flex h-8 min-w-0 items-center justify-center rounded-lg px-3 text-xs font-medium transition';
        $tabOn = 'bg-violet-500/15 text-white ring-1 ring-inset ring-violet-500/30';
        $tabOff = 'text-zinc-400 hover:bg-white/[0.04] hover:text-white';
        $field = 'rounded-lg border border-white/10 bg-white/[0.03] py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20';
        $th = 'whitespace-nowrap px-4 py-3 text-xs font-medium text-zinc-400 first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
        $td = 'px-4 py-3 align-middle first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
    @endphp

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Kelola token" description="Saldo token pengguna dan riwayat transaksinya." />

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-4">
            <x-dash.stat label="Saldo token" :value="$summary['balance']" unit="token" icon="gem" hint="Total di semua workspace" />
            <x-dash.stat label="Token masuk" :value="$summary['in']" unit="token" icon="trending-up" hint="Top up, bonus, dan pengembalian" />
            <x-dash.stat label="Token keluar" :value="$summary['out']" unit="token" icon="zap" hint="Terpakai untuk AI atau dikurangi admin" />
        </div>

        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <nav aria-label="Informasi token" class="grid grid-cols-2 gap-1 rounded-xl border border-white/[0.08] bg-white/[0.02] p-1 sm:w-fit">
                @foreach ($tabs as $key => $label)
                    <a href="{{ $tabUrl($key) }}" @if ($tab === $key) aria-current="page" @endif class="{{ $tabBtn }} {{ $tab === $key ? $tabOn : $tabOff }}">{{ $label }}</a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('admin.tokens') }}" role="search" class="flex flex-col gap-2 sm:flex-row">
                @unless ($isHistory)
                    <input type="hidden" name="tab" value="saldo">
                @endunless
                <label for="list-search" class="sr-only">{{ $isHistory ? 'Cari transaksi token' : 'Cari workspace atau pemilik' }}</label>
                <div class="relative min-w-0 sm:w-72">
                    <x-dash.icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-500" />
                    <input id="list-search" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="{{ $isHistory ? 'Cari transaksi token' : 'Cari workspace atau pemilik' }}" class="{{ $field }} w-full pl-9 pr-3">
                </div>
                @if ($isHistory)
                <label for="list-period" class="sr-only">Periode</label>
                <select id="list-period" name="period" class="{{ $field }} px-3 sm:w-44">
                    @foreach ($periods as $value => $text)
                        <option value="{{ $value }}" @selected($period === (string) $value)>{{ $text }}</option>
                    @endforeach
                </select>
                @endif
                <x-dash.button type="submit">Cari</x-dash.button>
            </form>
        </div>

        <x-dash.section :title="$tabs[$tab]" :description="$search !== '' ? 'Hasil pencarian “' . $search . '”' : 'Terbaru di atas'" :padded="false">
            @if ($filtered)
                <x-slot:actions>
                    <x-dash.button size="sm" variant="ghost" :href="route('admin.tokens', $isHistory ? [] : ['tab' => 'saldo'])" icon="x">Hapus filter</x-dash.button>
                </x-slot:actions>
            @endif

            @if ($rows->isEmpty())
                <div class="p-5 sm:p-6">
                    <x-dash.empty-state :icon="$filtered ? 'search' : 'gem'" :title="$isHistory ? 'Data transaksi tidak tersedia' : 'Data workspace tidak tersedia'" :description="$filtered ? 'Coba kata kunci' . ($isHistory ? ' atau periode' : '') . ' lain.' : null" />
                </div>
            @elseif ($isHistory)
                <ul class="divide-y divide-white/[0.06] sm:hidden">
                    @foreach ($rows as $transaction)
                        <li class="flex items-start justify-between gap-3 px-5 py-3.5">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-white">{{ $transaction->user->name ?? 'Pengguna dihapus' }}</p>
                                <p class="truncate text-xs text-zinc-300">{{ $typeOf($transaction)[0] }}</p>
                                <p class="truncate text-xs text-zinc-400">{{ $transaction->workspace->name ?? 'Workspace dihapus' }} · {{ $transaction->created_at->format('d M Y, H:i') }}</p>
                            </div>
                            <p @class(['shrink-0 text-sm font-medium tabular-nums', 'text-emerald-300' => $transaction->amount > 0, 'text-zinc-300' => $transaction->amount <= 0])>{{ $signed($transaction->amount) }}</p>
                        </li>
                    @endforeach
                </ul>

                <div class="relative hidden overflow-x-auto sm:block">
                    <table class="w-full min-w-[760px] text-sm">
                        <thead class="border-b border-white/5">
                            <tr>
                                <th scope="col" class="{{ $th }} text-left">Waktu</th>
                                <th scope="col" class="{{ $th }} text-left">Pengguna</th>
                                <th scope="col" class="{{ $th }} text-left">Workspace</th>
                                <th scope="col" class="{{ $th }} text-left">Transaksi</th>
                                <th scope="col" class="{{ $th }} text-right">Token</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.06]">
                            @foreach ($rows as $transaction)
                                @php [$typeLabel, $typeColor] = $typeOf($transaction); @endphp
                                <tr class="transition-colors hover:bg-white/[0.02]">
                                    <td class="{{ $td }} whitespace-nowrap">
                                        <span class="block text-zinc-200">{{ $transaction->created_at->format('d M Y') }}</span>
                                        <span class="text-xs text-zinc-400">{{ $transaction->created_at->format('H:i') }}</span>
                                    </td>
                                    <td class="{{ $td }}">
                                        <span class="block max-w-56 truncate font-medium text-white">{{ $transaction->user->name ?? 'Pengguna dihapus' }}</span>
                                        <span class="block max-w-56 truncate text-xs text-zinc-400">{{ $transaction->user->email ?? '' }}</span>
                                    </td>
                                    <td class="{{ $td }}"><span class="block max-w-48 truncate text-zinc-300">{{ $transaction->workspace->name ?? 'Workspace dihapus' }}</span></td>
                                    <td class="{{ $td }}">
                                        <x-dash.badge :variant="$typeColor">{{ $typeLabel }}</x-dash.badge>
                                        <span class="mt-1 block max-w-64 truncate text-xs text-zinc-400" title="{{ $transaction->description }}">{{ $transaction->description }}</span>
                                    </td>
                                    <td @class([$td, 'whitespace-nowrap text-right font-medium tabular-nums', 'text-emerald-300' => $transaction->amount > 0, 'text-zinc-300' => $transaction->amount <= 0])>{{ $signed($transaction->amount) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $rows->links('admin.partials.pagination') }}
            @else
                <ul class="divide-y divide-white/[0.06]">
                    @foreach ($rows as $workspace)
                        <li class="flex items-center gap-3 px-5 py-3.5 sm:px-6">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-white">{{ $workspace->name }}</p>
                                <p class="truncate text-xs text-zinc-400">{{ $workspace->owner->name ?? 'Pengguna dihapus' }}<span class="hidden sm:inline">{{ $workspace->owner ? ' · ' . $workspace->owner->email : '' }}</span></p>
                            </div>
                            <p class="shrink-0 text-sm text-zinc-400"><strong class="font-medium tabular-nums text-emerald-300">{{ $count($workspace->tokens_balance) }}</strong> token</p>
                            <x-dash.button size="sm" onclick="document.getElementById('modal-workspace-{{ $workspace->id }}').showModal()" aria-label="Atur saldo {{ $workspace->name }}">Atur</x-dash.button>

                            <dialog id="modal-workspace-{{ $workspace->id }}" class="m-auto rounded-2xl border border-white/10 bg-[#100f1b] p-6 text-white max-w-md w-full shadow-2xl backdrop:bg-black/75 backdrop:backdrop-blur-xs">
                                        <form action="{{ route('admin.workspaces.adjust-tokens', $workspace->id) }}" method="POST" class="space-y-4 text-left">
                                            @csrf
                                            <div class="flex items-center justify-between border-b border-white/5 pb-3">
                                                <div>
                                                    <h3 class="text-base font-semibold text-white">Atur saldo token</h3>
                                                    <p class="text-xs text-zinc-400">{{ $workspace->name }} (Saat ini: {{ $workspace->tokens_balance }} Token)</p>
                                                </div>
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
                        </li>
                    @endforeach
                </ul>

                {{ $rows->links('admin.partials.pagination') }}
            @endif
        </x-dash.section>
    </div>
@endsection
