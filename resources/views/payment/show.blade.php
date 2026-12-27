@extends('layouts.dashboard', ['activeId' => 'pricing'])

@section('title', 'Bayar token')
@section('page_title', 'Bayar token')

@section('content')
    @php
        $price = 'Rp ' . number_format($payment->amount, 0, ',', '.');
        $tokens = number_format($payment->tokens, 0, ',', '.') . ' token';
        $workspaceName = $payment->workspace?->name; // Null when that workspace was deleted
        $secondsLeft = $payment->expires_at ? max(0, (int) now()->diffInSeconds($payment->expires_at)) : 0;
        $noQr = ! $payment->qr_url; // Midtrans could not make the QR code (PaymentController::mintaQr)
        $sandbox = ! $noQr && ! config('midtrans.is_production'); // Shows how to pay in the Midtrans simulator

        // Which box shows before Alpine starts; the state getter below keeps the same rules
        $state = match (true) {
            $payment->status === 'settlement' => 'paid',
            $payment->status === 'pending' && ! $noQr && $secondsLeft > 0 => 'waiting',
            default => 'expired',
        };
    @endphp

    {{-- QRIS payment: 'waiting' (QR and countdown) -> 'paid', or 'expired' (also when there is no QR) with a button for a new one --}}
    <div
        @class(['lp-body mx-auto flex w-full max-w-md flex-col gap-6 pb-6', 'lg:max-w-4xl' => $state === 'waiting'])
        x-bind:class="{ 'lg:max-w-4xl': state === 'waiting' }"
        x-data="{
            status: @js($payment->status),
            left: @js($secondsLeft),
            expiresAt: @js($noQr ? 0 : ($payment->expires_at?->getTimestampMs() ?? 0)),
            // Server clock minus this device's clock, so a device with a wrong clock still counts down correctly
            clockOffset: @js(now()->getTimestampMs()) - Date.now(),
            timers: [],

            get state() {
                if (this.status === 'settlement') return 'paid';
                return this.status === 'pending' && this.left > 0 ? 'waiting' : 'expired';
            },

            get clock() {
                return [Math.floor(this.left / 60), this.left % 60].map((part) => String(part).padStart(2, '0')).join(':');
            },

            // How much of the time is left, for the bar under the QR
            get progress() {
                return Math.min(100, this.left / @js(max(1, config('midtrans.qr_expiry_minutes') * 60)) * 100);
            },

            init() {
                if (this.state === 'paid' || ! this.expiresAt) return;
                this.timers = [setInterval(() => this.tick(), 1000), setInterval(() => this.check(), 5000)];
                this.tick();
                this.check();
            },

            tick() {
                this.left = Math.max(0, Math.ceil((this.expiresAt - Date.now() - this.clockOffset) / 1000));
            },

            async check() {
                if (this.state === 'paid' || ! this.expiresAt) return;
                try {
                    const response = await fetch(@js(route('payment.status', $payment)), { headers: { 'Accept': 'application/json' } });
                    if (response.ok) {
                        const { status } = await response.json();
                        if (this.state === 'paid') return; // A newer check already saw the payment, so this answer is outdated
                        this.status = status;

                        // The Back button can restore an old copy of this page: take the time from the server again
                        const offset = Date.parse(response.headers.get('Date')) - Date.now();
                        if (Math.abs(offset - this.clockOffset) > 2000) this.clockOffset = offset;
                        this.tick();
                    }
                } catch (e) {
                    // No connection: the next check tries again
                }
                // A payment made at the last second is reported a little later, so keep checking for 2 more minutes
                if (this.state === 'paid' || Date.now() + this.clockOffset > this.expiresAt + 120000) this.stop();
            },

            stop() {
                this.timers.forEach((id) => clearInterval(id));
                this.timers = [];
            },

            destroy() {
                this.stop();
            },
        }"
        x-on:visibilitychange.document="document.visibilityState === 'visible' && check()"
    >
        <x-dash.page-header :title="'Pembayaran ' . $payment->packageName()" class="wrap-anywhere" />

        <p class="sr-only" role="status" x-text="{ waiting: '', expired: @js($noQr ? '' : 'Waktu pembayaran habis.'), paid: 'Pembayaran berhasil.' }[state]"></p>

        {{-- Checkout: order on the left, QRIS card on the right (on a phone the QR comes first) --}}
        <div id="qr-box" x-show="state === 'waiting'" @if ($state !== 'waiting') style="display: none;" @endif class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_20rem] lg:grid-rows-[auto_1fr] lg:gap-x-6">
            <x-dash.section title="Ringkasan pesanan" class="order-2 min-w-0 lg:order-none">
                <x-slot:actions><x-dash.badge variant="amber" dot>Menunggu pembayaran</x-dash.badge></x-slot:actions>
                <dl class="flex flex-col gap-3 text-sm">
                    <div class="flex items-start justify-between gap-4">
                        <dt class="text-zinc-400">{{ $payment->packageName() }}</dt>
                        <dd class="shrink-0 text-zinc-200">{{ $tokens }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-4">
                        <dt class="shrink-0 text-zinc-400">ID pembayaran</dt>
                        <dd class="min-w-0 break-all text-right text-zinc-200">{{ $payment->order_id }}</dd>
                    </div>
                    <div class="mt-1 flex items-center justify-between gap-4 border-t border-white/[0.08] pt-4">
                        <dt class="font-medium text-white">Total bayar</dt>
                        <dd class="lp-heading-font shrink-0 text-2xl font-semibold text-white">{{ $price }}</dd>
                    </div>
                </dl>
            </x-dash.section>

            @if ($sandbox)
                {{-- Money paid to a sandbox QR with a real app is lost: https://docs.midtrans.com/docs/testing-payment-on-sandbox --}}
                <div class="order-3 flex min-w-0 flex-col gap-3 self-start rounded-2xl lg:order-none border border-dashed border-white/15 p-4 sm:px-6">
                    <p id="sandbox-note" class="text-xs leading-relaxed text-zinc-400"><span class="font-medium text-amber-300">Mode uji coba:</span> jangan scan pakai aplikasi asli, uangnya bisa hilang.</p>
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start">
                        <x-dash.copy-field class="sm:flex-1" :value="$payment->qr_url" label="alamat QR" one-line />
                        <x-dash.button variant="secondary" icon-right="external" href="https://simulator.sandbox.midtrans.com/v2/qris/index" target="_blank" rel="noopener" class="shrink-0">Buka simulator</x-dash.button>
                    </div>
                </div>
            @endif

            {{-- Always black on white, also in dark mode, or scanners cannot read it --}}
            <div class="lp-reveal order-1 w-full self-start overflow-hidden rounded-2xl border border-white/10 bg-white text-center text-[#18181b] shadow-xl shadow-black/10 lg:order-none lg:col-start-2 lg:row-span-2 lg:row-start-1">
                <p class="lp-heading-font bg-violet-600 px-5 py-3 text-xl font-bold tracking-wide text-[#ffffff]">QRIS</p>
                <div class="p-5">
                    @unless ($noQr)
                        <img src="{{ $payment->qr_url }}" width="256" height="256" class="mx-auto block aspect-square h-auto w-full max-w-64 object-contain text-xs" alt="Kode QRIS pembayaran. Kalau gambarnya tidak muncul, muat ulang halaman ini.">
                    @endunless
                </div>
                <div class="border-t border-dashed border-[#d4d4d8] px-5 py-4">
                    <div class="flex items-center justify-between text-sm text-[#52525b]">
                        <span>Bayar dalam</span>
                        <strong id="timer" role="timer" class="lp-heading-font text-lg font-semibold tabular-nums text-[#18181b]" x-text="clock">{{ sprintf('%02d:%02d', intdiv($secondsLeft, 60), $secondsLeft % 60) }}</strong>
                    </div>
                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-[#ede9fe]" aria-hidden="true">
                        <div class="h-full rounded-full bg-violet-600 transition-[width] duration-1000 ease-linear" x-bind:style="{ width: progress + '%' }"></div>
                    </div>
                </div>
            </div>

            @if (config('midtrans.is_production'))
                <x-dash.section title="Cara bayar" class="order-3 min-w-0 self-start lg:order-none">
                    <ol class="flex list-decimal flex-col gap-2 pl-4 text-sm leading-relaxed text-zinc-300">
                        <li>Scan pakai aplikasi e-wallet atau <span class="whitespace-nowrap">m-banking</span> yang mendukung QRIS.<span class="sm:hidden"> Bayar dari HP ini? Screenshot kode QR-nya, lalu unggah di aplikasi itu.</span></li>
                        <li>Pastikan totalnya {{ $price }}, lalu bayar.</li>
                        <li>Tunggu di halaman ini sampai token masuk.</li>
                    </ol>
                </x-dash.section>
            @endif
        </div>

        <x-dash.section x-show="state !== 'waiting'" :style="$state === 'waiting' ? 'display: none;' : null">
            <div id="expired-box" x-show="state === 'expired'" @if ($state !== 'expired') style="display: none;" @endif>
                <x-dash.empty-state
                    :bordered="false"
                    :icon="$noQr ? 'alert' : 'clock'"
                    :title="$noQr ? 'Kode QR belum berhasil dibuat' : 'Waktu pembayaran habis'"
                    :description="$noQr
                        ? 'Layanan pembayaran sedang bermasalah. Coba lagi sebentar lagi.'
                        : 'Kode QR ini sudah tidak berlaku. Kalau kamu sudah membayar, jangan bayar lagi, cukup muat ulang halaman ini dalam beberapa menit.'"
                >
                    <form method="POST" action="{{ route('payment.regenerate', $payment) }}" x-data="{ busy: false }" x-on:submit="busy = true" x-on:pageshow.window="busy = false">
                        @csrf
                        <x-dash.button type="submit" variant="primary" icon="refresh" x-bind:disabled="busy">{{ $noQr ? 'Coba lagi' : 'Buat QR baru' }}</x-dash.button>
                    </form>
                </x-dash.empty-state>
            </div>

            <div id="paid-box" x-show="state === 'paid'" @if ($state !== 'paid') style="display: none;" @endif class="flex flex-col items-center gap-6 py-4 text-center">
                <span class="flex h-16 w-16 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-300 ring-8 ring-emerald-500/5"><x-dash.icon name="check" class="h-8 w-8" stroke="2.4" /></span>
                <div class="wrap-anywhere">
                    <p class="text-sm font-medium text-emerald-300">Pembayaran berhasil</p>
                    <p class="lp-heading-font mt-1 text-3xl font-semibold text-white">{{ $price }}</p>
                    <p class="mt-2 text-sm text-zinc-400">{{ $tokens }} sudah masuk ke {{ $workspaceName ?? 'saldomu' }}.</p>
                </div>
                <dl class="flex w-full flex-col gap-3 border-t border-dashed border-white/15 pt-5 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-zinc-400">Paket</dt><dd class="text-right text-zinc-200">{{ $payment->packageName() }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="shrink-0 text-zinc-400">ID pembayaran</dt><dd class="min-w-0 break-all text-right text-zinc-200">{{ $payment->order_id }}</dd></div>
                </dl>
                <x-dash.button variant="primary" href="/dashboard/pricing" class="w-full">Lihat saldo token</x-dash.button>
            </div>
        </x-dash.section>

        <p x-show="state === 'expired'" @if ($state !== 'expired') style="display: none;" @endif class="break-all text-center text-xs text-zinc-400">ID pembayaran: {{ $payment->order_id }}</p>
    </div>
@endsection
