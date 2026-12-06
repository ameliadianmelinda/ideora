@extends('layouts.admin')

@section('title', 'Ringkasan')

@section('content')
    @php
        $rupiah = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');
        $count = fn ($value) => number_format((float) $value, 0, ',', '.');
        // "Top Up: Paket Starter (+50 Token)" -> "Paket Starter (+50 Token)"
        $packageOf = fn ($payment) => \Illuminate\Support\Str::after($payment->description, 'Top Up: ');
        $initialOf = fn ($name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));
    @endphp

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Ringkasan" description="Pantau pembayaran, pengguna, dan proyek di seluruh ideora." />

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3">
            <x-dash.stat label="Pendapatan bulan ini" :value="$rupiah($stats['revenue_month'])" icon="wallet" :hint="$count($stats['payments_month']) . ' pembayaran'" :href="route('admin.payments')" link-label="Detail" />
            <x-dash.stat label="Total pendapatan" :value="$rupiah($stats['revenue_total'])" icon="receipt" hint="Sejak awal" />
            <x-dash.stat label="Pengguna" :value="$stats['users']" unit="akun" icon="users" :hint="'+' . $count($stats['users_week']) . ' dalam 7 hari'" :href="route('admin.users')" />
            <x-dash.stat label="Proyek" :value="$stats['projects']" unit="proyek" icon="folder" :hint="'+' . $count($stats['projects_week']) . ' dalam 7 hari'" :href="route('admin.projects')" />
            <x-dash.stat label="Token terpakai" :value="$stats['tokens_used']" unit="token" icon="zap" hint="Untuk generate dan ubah dengan AI" />
            <x-dash.stat label="Saldo token" :value="$stats['tokens_balance']" unit="token" icon="gem" hint="Total di semua workspace" :href="route('admin.workspaces')" />
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-dash.section title="Pembayaran terbaru" description="5 pembelian token terakhir" :padded="false">
                <x-slot:actions>
                    <x-dash.button size="sm" variant="ghost" :href="route('admin.payments')" icon-right="arrow-right">Semua</x-dash.button>
                </x-slot:actions>

                @if ($recentPayments->isEmpty())
                    <div class="p-5 sm:p-6">
                        <x-dash.empty-state icon="receipt" title="Belum ada pembayaran" description="Pembelian token dari halaman Token & harga akan muncul di sini." />
                    </div>
                @else
                    <ul class="divide-y divide-white/[0.06]">
                        @foreach ($recentPayments as $payment)
                            <li class="flex items-center gap-3 px-5 py-3.5 sm:px-6">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-emerald-500/25 bg-emerald-500/10 text-emerald-300">
                                    <x-dash.icon name="gem" class="h-4 w-4" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-white">{{ $payment->user->name ?? 'Pengguna dihapus' }}</p>
                                    <p class="truncate text-xs text-zinc-400">{{ $packageOf($payment) }} · {{ $payment->created_at->format('d M Y, H:i') }}</p>
                                </div>
                                <p class="shrink-0 text-sm font-medium tabular-nums text-emerald-300">{{ $payment->price !== null ? $rupiah($payment->price) : '–' }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-dash.section>

            <x-dash.section title="Pengguna baru" description="5 akun yang terakhir mendaftar" :padded="false">
                <x-slot:actions>
                    <x-dash.button size="sm" variant="ghost" :href="route('admin.users')" icon-right="arrow-right">Semua</x-dash.button>
                </x-slot:actions>

                @if ($recentUsers->isEmpty())
                    <div class="p-5 sm:p-6">
                        <x-dash.empty-state icon="users" title="Belum ada pengguna" description="Akun yang mendaftar lewat email atau Google akan muncul di sini." />
                    </div>
                @else
                    <ul class="divide-y divide-white/[0.06]">
                        @foreach ($recentUsers as $member)
                            <li class="flex items-center gap-3 px-5 py-3.5 sm:px-6">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-white/10 bg-white/[0.04] text-xs font-semibold text-zinc-200" aria-hidden="true">{{ $initialOf($member->name) }}</span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-white">{{ $member->name }}</p>
                                    <p class="truncate text-xs text-zinc-400">{{ $member->email }}</p>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <x-dash.badge :variant="$member->google_id ? 'violet' : 'neutral'">{{ $member->google_id ? 'Google' : 'Email' }}</x-dash.badge>
                                    <span class="text-[11px] text-zinc-400">{{ $member->created_at->format('d M Y') }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-dash.section>
        </div>
    </div>
@endsection
