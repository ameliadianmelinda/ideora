@extends('layouts.admin')

@section('title', 'Pembayaran')

@section('content')
    @php
        $rupiah = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');
        $count = fn ($value) => number_format((float) $value, 0, ',', '.');
        $isPayments = $tab === 'payments';
        $filtered = $search !== '' || $period !== 'all';

        // Same labels as Analitik in the dashboard (complete Tailwind class names)
        $types = [
            'generation' => ['label' => 'Generate proyek', 'chip' => 'border-violet-500/25 bg-violet-500/10 text-violet-300'],
            'modification' => ['label' => 'Ubah dengan AI', 'chip' => 'border-violet-500/15 bg-violet-500/5 text-violet-200'],
            'ui_generation' => ['label' => 'Generate tampilan', 'chip' => 'border-violet-500/15 bg-violet-500/5 text-violet-200'],
            'refund' => ['label' => 'Token dikembalikan', 'chip' => 'border-emerald-500/25 bg-emerald-500/10 text-emerald-300'],
            'bonus' => ['label' => 'Bonus selamat datang', 'chip' => 'border-emerald-500/25 bg-emerald-500/10 text-emerald-300'],
            'top_up' => ['label' => 'Top up token', 'chip' => 'border-emerald-500/25 bg-emerald-500/10 text-emerald-300'],
        ];
        $otherType = ['label' => 'Aktivitas lain', 'chip' => 'border-white/10 bg-white/[0.04] text-zinc-400'];

        $tabs = ['payments' => 'Pembayaran', 'all' => 'Semua transaksi token'];
        $periods = ['all' => 'Semua waktu', '7' => '7 hari terakhir', '30' => '30 hari terakhir', '90' => '90 hari terakhir'];
        // Switching tabs keeps the search and the period
        $tabUrl = fn ($key) => route('admin.payments', array_filter([
            'tab' => $key === 'all' ? 'all' : null,
            'q' => $search !== '' ? $search : null,
            'period' => $period !== 'all' ? $period : null,
        ]));

        $tabBtn = 'inline-flex h-8 min-w-0 items-center justify-center rounded-lg px-3 text-xs font-medium transition';
        $tabOn = 'bg-violet-500/15 text-white ring-1 ring-inset ring-violet-500/30';
        $tabOff = 'text-zinc-400 hover:bg-white/[0.04] hover:text-white';
        $field = 'rounded-lg border border-white/10 bg-white/[0.03] py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20';
        $th = 'whitespace-nowrap px-4 py-3 text-xs font-medium text-zinc-500 first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
        $td = 'px-4 py-3 align-middle first:pl-5 last:pr-5 sm:first:pl-6 sm:last:pr-6';
    @endphp

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Pembayaran" description="Pembelian token dari semua workspace, lengkap dengan nominalnya. Tab kedua menampilkan semua pergerakan token." />

        {{-- Token purchases are simulated (WorkspaceController::buyTokens): say so honestly --}}
        <div role="note" class="flex items-start gap-3 rounded-xl border border-amber-500/20 bg-amber-500/[0.06] p-3.5 text-xs leading-relaxed text-amber-100">
            <x-dash.icon name="info" class="mt-0.5 h-4 w-4 shrink-0 text-amber-300" />
            <p>Pembelian token masih <strong class="font-medium text-white">simulasi</strong>: belum terhubung ke payment gateway, jadi belum ada uang yang benar-benar masuk.</p>
        </div>

        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <nav aria-label="Jenis transaksi" class="grid grid-cols-2 gap-1 rounded-xl border border-white/[0.08] bg-white/[0.02] p-1 sm:w-fit">
                @foreach ($tabs as $key => $label)
                    <a href="{{ $tabUrl($key) }}" @if ($tab === $key) aria-current="page" @endif class="{{ $tabBtn }} {{ $tab === $key ? $tabOn : $tabOff }}">{{ $label }}</a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('admin.payments') }}" role="search" class="flex flex-col gap-2 sm:flex-row">
                @unless ($isPayments)
                    <input type="hidden" name="tab" value="all">
                @endunless
                <label for="payments-search" class="sr-only">Cari pengguna (nama atau email) atau workspace</label>
                <div class="relative min-w-0 sm:w-72">
                    <x-dash.icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-500" />
                    <input id="payments-search" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Cari pengguna atau workspace" class="{{ $field }} w-full pl-9 pr-3">
                </div>
                <label for="payments-period" class="sr-only">Periode</label>
                <select id="payments-period" name="period" class="{{ $field }} px-3 sm:w-44">
                    @foreach ($periods as $value => $label)
                        <option value="{{ $value }}" @selected($period === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-dash.button type="submit">Terapkan</x-dash.button>
            </form>
        </div>

        {{-- Totals of the list below (with the same filters) --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-4">
            @if ($isPayments)
                <x-dash.stat label="Pendapatan" :value="$rupiah($summary->revenue)" icon="wallet" :hint="$periods[$period]" />
                <x-dash.stat label="Pembayaran" :value="(int) $summary->total" unit="transaksi" icon="receipt" :hint="$periods[$period]" />
                <x-dash.stat label="Token terjual" :value="(int) $summary->tokens_in" unit="token" icon="gem" :hint="$periods[$period]" />
            @else
                <x-dash.stat label="Transaksi" :value="(int) $summary->total" unit="transaksi" icon="activity" :hint="$periods[$period]" />
                <x-dash.stat label="Token masuk" :value="(int) $summary->tokens_in" unit="token" icon="trending-up" hint="Top up, bonus, dan pengembalian" />
                <x-dash.stat label="Token keluar" :value="(int) $summary->tokens_out" unit="token" icon="zap" hint="Generate dan ubah dengan AI" />
            @endif
        </div>

        <x-dash.section :title="$isPayments ? 'Riwayat pembayaran' : 'Riwayat transaksi token'" :description="$search !== '' ? 'Hasil pencarian “' . $search . '”' : 'Terbaru di atas'" :padded="false">
            @if ($filtered)
                <x-slot:actions>
                    <x-dash.button size="sm" variant="ghost" :href="$isPayments ? route('admin.payments') : route('admin.payments', ['tab' => 'all'])" icon="x">Hapus filter</x-dash.button>
                </x-slot:actions>
            @endif

            @if ($transactions->isEmpty())
                <div class="p-5 sm:p-6">
                    @if ($filtered)
                        <x-dash.empty-state icon="search" title="Tidak ada yang cocok" description="Coba kata kunci atau periode lain." />
                    @else
                        <x-dash.empty-state icon="receipt" :title="$isPayments ? 'Belum ada pembayaran' : 'Belum ada transaksi'" :description="$isPayments ? 'Pembelian token dari halaman Token & harga akan muncul di sini.' : 'Setiap token yang masuk atau terpakai akan tercatat di sini.'" />
                    @endif
                </div>
            @else
                {{-- Phones: a list that keeps the amount in view instead of the wide table --}}
                <ul class="divide-y divide-white/[0.06] sm:hidden">
                    @foreach ($transactions as $transaction)
                        @php
                            $type = $types[$transaction->type] ?? $otherType;
                            $amount = (int) $transaction->amount;
                            $tokensText = ($amount > 0 ? '+' : ($amount < 0 ? '−' : '')) . $count(abs($amount)) . ' token';
                        @endphp
                        <li class="flex items-start justify-between gap-3 px-5 py-3.5">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-white">{{ $transaction->user->name ?? 'Pengguna dihapus' }}</p>
                                <p class="truncate text-xs text-zinc-300">{{ $isPayments ? \Illuminate\Support\Str::after($transaction->description, 'Top Up: ') : $type['label'] }}</p>
                                <p class="truncate text-xs text-zinc-400">{{ $transaction->workspace->name ?? 'Workspace dihapus' }} · {{ $transaction->created_at->format('d M Y, H:i') }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                @if ($isPayments)
                                    <p class="text-sm font-medium tabular-nums text-emerald-300">{{ $transaction->price !== null ? $rupiah($transaction->price) : '–' }}</p>
                                    <p class="text-xs tabular-nums text-zinc-500">{{ $tokensText }}</p>
                                @else
                                    <p @class(['text-sm font-medium tabular-nums', 'text-emerald-300' => $amount > 0, 'text-zinc-300' => $amount <= 0])>{{ $tokensText }}</p>
                                    @if ($transaction->price !== null)
                                        <p class="text-xs tabular-nums text-zinc-500">{{ $rupiah($transaction->price) }}</p>
                                    @endif
                                @endif
                            </div>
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
                                <th scope="col" class="{{ $th }} text-left">{{ $isPayments ? 'Paket' : 'Jenis' }}</th>
                                <th scope="col" class="{{ $th }} text-right">Token</th>
                                {{-- Only purchases have an amount in Rupiah --}}
                                @if ($isPayments)
                                    <th scope="col" class="{{ $th }} text-right">Nominal</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.06]">
                            @foreach ($transactions as $transaction)
                                @php
                                    $type = $types[$transaction->type] ?? $otherType;
                                    $amount = (int) $transaction->amount;
                                @endphp
                                <tr class="transition-colors hover:bg-white/[0.02]">
                                    <td class="{{ $td }} whitespace-nowrap">
                                        <span class="block text-zinc-200">{{ $transaction->created_at->format('d M Y') }}</span>
                                        <span class="text-xs text-zinc-400">{{ $transaction->created_at->format('H:i') }}</span>
                                    </td>
                                    <td class="{{ $td }}">
                                        <span class="block max-w-56 truncate font-medium text-white">{{ $transaction->user->name ?? 'Pengguna dihapus' }}</span>
                                        <span class="block max-w-56 truncate text-xs text-zinc-400">{{ $transaction->user->email ?? '' }}</span>
                                    </td>
                                    <td class="{{ $td }}">
                                        <span class="block max-w-48 truncate text-zinc-300">{{ $transaction->workspace->name ?? 'Workspace dihapus' }}</span>
                                    </td>
                                    <td class="{{ $td }}">
                                        @if ($isPayments)
                                            <span class="block max-w-64 truncate text-zinc-300">{{ \Illuminate\Support\Str::after($transaction->description, 'Top Up: ') }}</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium {{ $type['chip'] }}">{{ $type['label'] }}</span>
                                            <span class="mt-1 block max-w-64 truncate text-xs text-zinc-500">{{ $transaction->description }}</span>
                                        @endif
                                    </td>
                                    <td @class([$td, 'whitespace-nowrap text-right font-medium tabular-nums', 'text-emerald-300' => $amount > 0, 'text-zinc-300' => $amount <= 0])>
                                        {{ $amount > 0 ? '+' : ($amount < 0 ? '−' : '') }}{{ $count(abs($amount)) }}
                                    </td>
                                    @if ($isPayments)
                                        <td class="{{ $td }} whitespace-nowrap text-right tabular-nums text-zinc-200">
                                            {{ $transaction->price !== null ? $rupiah($transaction->price) : '–' }}
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $transactions->links('admin.partials.pagination') }}
            @endif
        </x-dash.section>
    </div>
@endsection
