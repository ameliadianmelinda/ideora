@extends('layouts.admin')

@section('title', 'Pembayaran')

@section('content')
    @php
        $rupiah = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');
        $filtered = $search !== '' || $period !== 'all' || $status !== 'all';
        $tabs = ['all' => 'Semua', 'success' => 'Berhasil', 'waiting' => 'Menunggu', 'failed' => 'Gagal'];
        // Switching the status keeps the search and the period
        $tabUrl = fn ($key) => route('admin.payments', array_filter([
            'status' => $key !== 'all' ? $key : null,
            'q' => $search !== '' ? $search : null,
            'period' => $period !== 'all' ? $period : null,
        ]));
        $periods = ['all' => 'Semua waktu', '7' => '7 hari terakhir', '30' => '30 hari terakhir', '90' => '90 hari terakhir'];
        $tabBtn = 'inline-flex h-8 min-w-0 items-center justify-center rounded-lg px-3 text-xs font-medium transition';
        $tabOn = 'bg-violet-500/15 text-white ring-1 ring-inset ring-violet-500/30';
        $tabOff = 'text-zinc-400 hover:bg-white/[0.04] hover:text-white';
        $field = 'rounded-lg border border-white/10 bg-white/[0.03] py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20';
        $th = 'whitespace-nowrap px-4 py-3 text-xs font-medium text-zinc-400 first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
        $td = 'px-4 py-3 align-middle first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
    @endphp

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Pembayaran" description="Klik transaksi untuk melihat detailnya." />

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            <x-dash.stat label="Pendapatan" :value="$rupiah($summary['revenue'])" icon="wallet" />
            <x-dash.stat label="Berhasil" :value="$summary['success']" unit="transaksi" icon="check" />
            <x-dash.stat label="Menunggu" :value="$summary['waiting']" unit="transaksi" icon="clock" />
            <x-dash.stat label="Gagal" :value="$summary['failed']" unit="transaksi" icon="x" />
        </div>

        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <nav aria-label="Status pembayaran" class="grid grid-cols-4 gap-1 rounded-xl border border-white/[0.08] bg-white/[0.02] p-1 sm:w-fit">
                @foreach ($tabs as $key => $label)
                    <a href="{{ $tabUrl($key) }}" @if ($status === $key) aria-current="page" @endif class="{{ $tabBtn }} {{ $status === $key ? $tabOn : $tabOff }}">{{ $label }}</a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('admin.payments') }}" role="search" class="flex flex-col gap-2 sm:flex-row">
                @if ($status !== 'all')
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                <label for="list-search" class="sr-only">Cari nama, email, atau ID pembayaran</label>
                <div class="relative min-w-0 sm:w-72">
                    <x-dash.icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-500" />
                    <input id="list-search" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Cari nama, email, atau ID" class="{{ $field }} w-full pl-9 pr-3">
                </div>
                <label for="list-period" class="sr-only">Periode</label>
                <select id="list-period" name="period" class="{{ $field }} px-3 sm:w-44">
                    @foreach ($periods as $value => $text)
                        <option value="{{ $value }}" @selected($period === (string) $value)>{{ $text }}</option>
                    @endforeach
                </select>
                <x-dash.button type="submit">Cari</x-dash.button>
            </form>
        </div>

        <x-dash.section title="Riwayat pembayaran" :description="$search !== '' ? 'Hasil pencarian “' . $search . '”' : 'Terbaru di atas'" :padded="false">
            @if ($filtered)
                <x-slot:actions>
                    <x-dash.button size="sm" variant="ghost" :href="route('admin.payments')" icon="x">Hapus filter</x-dash.button>
                </x-slot:actions>
            @endif

            @if ($payments->isEmpty())
                <div class="p-5 sm:p-6">
                    @if ($filtered)
                        <x-dash.empty-state icon="search" title="Tidak ada yang cocok" description="Coba kata kunci, status, atau periode lain." />
                    @else
                        <x-dash.empty-state icon="receipt" title="Data transaksi belum tersedia" description="Pembelian dari halaman Token & harga akan muncul di sini." />
                    @endif
                </div>
            @else
                {{-- Phones: a list instead of the wide table --}}
                <ul class="divide-y divide-white/[0.06] sm:hidden">
                    @foreach ($payments as $payment)
                        <li>
                            <a href="{{ route('admin.payments.show', $payment) }}" class="flex items-start justify-between gap-3 px-5 py-3.5">
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-medium text-white">{{ $payment->user->name ?? 'Pengguna dihapus' }}</span>
                                    <span class="block truncate text-xs text-zinc-400">{{ $payment->packageName() }} · {{ $payment->created_at->format('d M Y, H:i') }}</span>
                                </span>
                                <span class="flex shrink-0 flex-col items-end gap-1">
                                    <span class="text-sm font-medium tabular-nums text-zinc-200">{{ $rupiah($payment->amount) }}</span>
                                    @include('admin.partials.payment-status')
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <div class="relative hidden overflow-x-auto sm:block">
                    <table class="w-full min-w-[720px] text-sm">
                        <thead class="border-b border-white/5">
                            <tr>
                                <th scope="col" class="{{ $th }} text-left">Waktu</th>
                                <th scope="col" class="{{ $th }} text-left">Pengguna</th>
                                <th scope="col" class="{{ $th }} text-left">Paket</th>
                                <th scope="col" class="{{ $th }} text-right">Nominal</th>
                                <th scope="col" class="{{ $th }} text-left">Status</th>
                                <th scope="col" class="{{ $th }}"><span class="sr-only">Detail</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.06]">
                            @foreach ($payments as $payment)
                                {{-- The link in the last cell covers the whole row --}}
                                <tr class="relative transition-colors hover:bg-white/[0.02]">
                                    <td class="{{ $td }} whitespace-nowrap">
                                        <span class="block text-zinc-200">{{ $payment->created_at->format('d M Y') }}</span>
                                        <span class="text-xs text-zinc-400">{{ $payment->created_at->format('H:i') }}</span>
                                    </td>
                                    <td class="{{ $td }}">
                                        <span class="block max-w-56 truncate font-medium text-white">{{ $payment->user->name ?? 'Pengguna dihapus' }}</span>
                                        <span class="block max-w-56 truncate text-xs text-zinc-400">{{ $payment->user->email ?? '' }}</span>
                                    </td>
                                    <td class="{{ $td }} text-zinc-300">{{ $payment->packageName() }}</td>
                                    <td class="{{ $td }} whitespace-nowrap text-right font-medium tabular-nums text-zinc-200">{{ $rupiah($payment->amount) }}</td>
                                    <td class="{{ $td }}">@include('admin.partials.payment-status')</td>
                                    <td class="{{ $td }} text-right">
                                        <a href="{{ route('admin.payments.show', $payment) }}" aria-label="Detail {{ $payment->order_id }}" class="inline-flex items-center gap-1 text-xs font-medium text-violet-300 after:absolute after:inset-0">Detail <x-dash.icon name="chevron-right" class="h-3.5 w-3.5" /></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $payments->links('admin.partials.pagination') }}
            @endif
        </x-dash.section>
    </div>
@endsection
