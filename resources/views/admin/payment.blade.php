@extends('layouts.admin')

@section('title', 'Detail pembayaran')

@section('content')
    @php
        $time = fn ($value) => $value ? $value->format('d M Y, H:i') . ' WIB' : '–';
        $result = $payment->result();
        $rows = array_filter([
            'ID pembayaran' => $payment->order_id,
            'Pengguna' => $payment->user->name ?? 'Pengguna dihapus',
            'Email' => $payment->user->email ?? '–',
            'Workspace' => $payment->workspace->name ?? 'Workspace dihapus',
            'Paket' => $payment->packageName(),
            'Metode' => 'QRIS',
            'Dibuat' => $time($payment->created_at),
            'Batas waktu' => $time($payment->expires_at),
            'Dibayar' => $result === 'success' ? $time($payment->paid_at) : null,
            'Alasan gagal' => match (true) {
                $result !== 'failed' => null,
                ! $payment->qr_url => 'Kode QR tidak berhasil dibuat',
                default => 'Tidak dibayar sampai batas waktu habis',
            },
        ]);
    @endphp

    <div class="mx-auto flex w-full max-w-xl flex-col gap-6 pb-6">
        <x-dash.page-header title="Detail pembayaran">
            <x-slot:actions><x-dash.button :href="route('admin.payments')" icon="arrow-left">Kembali</x-dash.button></x-slot:actions>
        </x-dash.page-header>

        <x-dash.section :title="'Rp ' . number_format($payment->amount, 0, ',', '.')">
            <x-slot:actions>@include('admin.partials.payment-status')</x-slot:actions>
            <dl class="flex flex-col gap-3.5 text-sm">
                @foreach ($rows as $label => $value)
                    <div class="flex items-start justify-between gap-4">
                        <dt class="shrink-0 text-zinc-400">{{ $label }}</dt>
                        <dd class="min-w-0 text-right text-zinc-200 wrap-anywhere">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-dash.section>
    </div>
@endsection
