@extends('layouts.dashboard')

@section('title', 'Token & harga')
@section('page_title', 'Token & harga')

@section('content')
    @php
        $authUser = auth()->user();
        $targetWorkspace = $authUser->currentWorkspace;
        $tokenBalance = (int) ($targetWorkspace->tokens_balance ?? 0);
        $hasOtherWorkspaces = $authUser->workspaces->count() > 1;
        $tokenCost = 10;
        $tokenIcon = asset('assets/icon-images/emerald-icon.png');
        $qrisImage = asset('assets/background-images/qris-test.png');

        // Keys, prices and token amounts must match WorkspaceController::buyTokens
        $tokenPacks = [
            [
                'key' => 'starter',
                'name' => 'Paket Starter',
                'cta' => 'Beli Starter',
                'description' => 'Cocok buat kamu yang baru mau mencoba merancang ide proyek pertama.',
                'price' => 'Rp 19.000',
                'tokens' => 50,
                'popular' => false,
            ],
            [
                'key' => 'popular',
                'name' => 'Paket Populer',
                'cta' => 'Beli Populer',
                'description' => 'Paling pas untuk mahasiswa dan developer pemula yang mau eksplorasi lebih jauh.',
                'price' => 'Rp 49.000',
                'tokens' => 150,
                'popular' => true,
            ],
            [
                'key' => 'developer',
                'name' => 'Paket Developer',
                'cta' => 'Beli Developer',
                'description' => 'Untuk freelancer, agensi, dan vibecoder yang sering membuat proyek.',
                'price' => 'Rp 99.000',
                'tokens' => 500,
                'popular' => false,
            ],
        ];
        $packNames = collect($tokenPacks)->pluck('name', 'key')->all();
    @endphp

    {{-- Checkout (simulated QRIS): confirm modal -> 'loading' -> 'qris' -> 'verifying' -> 'success' -> POST pricing.buy --}}
    <div class="lp-body mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6"
        x-data="{
            showConfirmModal: false,
            showQrisModal: false,
            selectedPackage: '',
            selectedPrice: '',
            selectedCredits: '',
            step: 'loading',
            currentForm: null,
            timers: [],
            packNames: @js($packNames),

            get selectedName() {
                return this.packNames[this.selectedPackage] || this.selectedPackage;
            },

            get isPaying() {
                return this.step === 'verifying' || this.step === 'success';
            },

            confirmPurchase(packageKey, price, credits, formElement) {
                if (this.showQrisModal) return;
                this.selectedPackage = packageKey;
                this.selectedPrice = price;
                this.selectedCredits = credits;
                this.currentForm = formElement;
                this.showConfirmModal = true;

                // The QR poster (~1 MB) is lazy: start loading it only once someone is about to pay
                const qrisImage = this.$refs && this.$refs.qrisImage;
                if (qrisImage) qrisImage.loading = 'eager';
            },

            schedule(delay, callback) {
                this.timers.push(setTimeout(callback, delay));
            },

            clearTimers() {
                this.timers.forEach((id) => clearTimeout(id));
                this.timers = [];
            },

            startPurchaseAfterConfirm() {
                if (! this.currentForm || this.showQrisModal) return;
                this.showConfirmModal = false;
                this.showQrisModal = true;
                this.step = 'loading';

                this.schedule(1000, () => {
                    this.step = 'qris';
                    this.schedule(3500, () => {
                        this.step = 'verifying';
                        this.schedule(1500, () => {
                            this.step = 'success';
                            this.schedule(1200, () => this.currentForm.submit());
                        });
                    });
                });
            },

            cancelPurchase() {
                if (this.isPaying) return;
                this.clearTimers();
                this.showQrisModal = false;
            },

            closeOnEscape() {
                if (this.showConfirmModal) {
                    this.showConfirmModal = false;
                } else if (this.showQrisModal) {
                    this.cancelPurchase();
                }
            },

            resetCheckout() {
                this.clearTimers();
                this.showConfirmModal = false;
                this.showQrisModal = false;
                this.step = 'loading';
            },

            destroy() {
                this.clearTimers();
            },
        }"
        x-on:keydown.escape.window="closeOnEscape()"
        x-on:pageshow.window="$event.persisted && resetCheckout()">

        <div class="@container relative isolate flex flex-col gap-8">
            {{-- Very subtle ambient light behind the header (same as Beranda) --}}
            <div class="pointer-events-none absolute inset-x-0 -top-10 -z-10 h-80 overflow-hidden" aria-hidden="true">
                <div class="lp-aurora absolute -top-28 left-1/3 h-80 w-[44rem] max-w-none -translate-x-1/2 rounded-full"></div>
            </div>

            <x-dash.page-header title="Top up token" description="Pilih paket yang pas buat kamu. 10 token cukup untuk 1x generate proyek baru atau 1x edit proyek." />

            @error('package')
                <div role="alert" class="flex items-start gap-3 rounded-2xl border border-red-500/25 bg-red-500/10 px-5 py-4 text-sm text-red-200">
                    <x-dash.icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
                    <p>Paket yang kamu pilih tidak dikenali. Coba pilih ulang paketnya ya.</p>
                </div>
            @enderror

            {{-- Where the tokens go --}}
            <section class="lp-reveal flex flex-col gap-4 rounded-2xl border border-white/[0.08] bg-[#100f1b] p-5 sm:px-6 @lg:flex-row @lg:items-center @lg:justify-between @lg:gap-6" style="--d: .05s" aria-label="Workspace tujuan token">
                @if ($targetWorkspace)
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-violet-500/20 bg-violet-500/10 text-violet-200">
                            <x-dash.icon name="layers" class="h-[18px] w-[18px]" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-xs text-zinc-400">Token akan masuk ke workspace</p>
                            <p class="mt-0.5 text-sm font-medium text-white wrap-break-word sm:text-base">{{ $targetWorkspace->name }}</p>
                            @if ($hasOtherWorkspaces)
                                <p class="mt-1 text-xs leading-relaxed text-zinc-400">Mau isi workspace lain? Ganti dulu lewat pemilih workspace di sidebar.</p>
                            @endif
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center justify-between gap-3 border-t border-white/5 pt-4 @lg:flex-col @lg:items-end @lg:gap-1 @lg:border-t-0 @lg:pt-0">
                        <span class="text-xs text-zinc-400">Saldo sekarang</span>
                        <span class="flex items-center gap-1.5">
                            <img src="{{ $tokenIcon }}" alt="" class="h-5 w-5 object-contain">
                            <span class="lp-heading-font text-2xl font-semibold tabular-nums text-white" data-count-to="{{ $tokenBalance }}">{{ number_format($tokenBalance, 0, ',', '.') }}</span>
                            <span class="text-sm text-zinc-400">token</span>
                        </span>
                    </div>
                @else
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-amber-500/25 bg-amber-500/10 text-amber-300">
                            <x-dash.icon name="alert" class="h-[18px] w-[18px]" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-white">Belum ada workspace aktif</p>
                            <p class="mt-1 text-xs leading-relaxed text-zinc-400">Token selalu masuk ke workspace. Buat workspace dulu, lalu pilih paketnya.</p>
                        </div>
                    </div>
                    <x-dash.button variant="primary" size="sm" icon="plus" x-on:click="createWorkspaceModalOpen = true">Buat workspace</x-dash.button>
                @endif
            </section>

            {{-- Token packs --}}
            <ul role="list" class="grid grid-cols-1 gap-6 @2xl:grid-cols-3 @2xl:gap-4 @5xl:gap-6" aria-label="Paket token">
                @foreach ($tokenPacks as $index => $pack)
                    <li @class([
                            'lp-reveal lp-card relative rounded-2xl',
                            'lp-card-active shadow-[0_24px_60px_-24px_rgba(139,92,246,0.55)]' => $pack['popular'],
                        ])
                        style="--d: {{ 100 + $index * 60 }}ms">
                        @if ($pack['popular'])
                            <span class="absolute -top-3 left-1/2 z-10 -translate-x-1/2 whitespace-nowrap rounded-full bg-linear-to-r from-violet-600 to-violet-500 px-3 py-1 text-xs font-medium text-white shadow-[0_6px_20px_-6px_rgba(139,92,246,0.8)]">Paling Populer</span>
                        @endif

                        <div @class([
                            'lp-card-inner relative flex flex-col gap-5 p-5 @5xl:p-6',
                            'bg-linear-to-b from-violet-500/[0.08] to-transparent' => $pack['popular'],
                        ])>
                            <div class="flex-1">
                                <h2 class="lp-heading-font text-lg font-medium text-white">{{ $pack['name'] }}</h2>
                                <p class="mt-1 text-sm leading-relaxed text-zinc-400">{{ $pack['description'] }}</p>
                            </div>

                            <div>
                                <p class="flex flex-wrap items-baseline gap-x-2">
                                    <span class="lp-heading-font text-3xl font-semibold tracking-tight text-white">{{ $pack['price'] }}</span>
                                    <span class="text-sm text-zinc-400">sekali bayar</span>
                                </p>
                                <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 bg-white/[0.04] px-2.5 py-1 text-sm font-medium text-white">
                                        <img src="{{ $tokenIcon }}" alt="" class="h-4 w-4 object-contain">
                                        {{ $pack['tokens'] }} token
                                    </span>
                                    <span class="text-xs text-zinc-400">Cukup untuk {{ intdiv($pack['tokens'], $tokenCost) }}x generate atau edit</span>
                                </div>
                            </div>

                            <form method="POST" action="{{ route('pricing.buy') }}" class="mt-auto"
                                x-on:submit.prevent="confirmPurchase(@js($pack['key']), @js($pack['price']), @js($pack['tokens']), $el)">
                                @csrf
                                <input type="hidden" name="package" value="{{ $pack['key'] }}">
                                <x-dash.button type="submit" :variant="$pack['popular'] ? 'primary' : 'secondary'" :disabled="! $targetWorkspace" class="w-full">{{ $pack['cta'] }}</x-dash.button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>

            {{-- What every pack includes (shown once instead of on every card) --}}
            <section class="lp-reveal rounded-2xl border border-white/[0.08] bg-[#100f1b] p-5 sm:px-6" style="--d: .28s" aria-labelledby="pricing-terms-title">
                <h2 id="pricing-terms-title" class="text-xs font-medium uppercase tracking-wider text-zinc-400">Berlaku untuk semua paket</h2>
                <ul role="list" class="mt-3 grid grid-cols-1 gap-x-8 gap-y-2.5 text-sm text-zinc-300 @2xl:grid-cols-2">
                    <li class="flex items-start gap-2.5">
                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-violet-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 12c-2-2.67-4-4-6-4a4 4 0 1 0 0 8c2 0 4-1.33 6-4Zm0 0c2 2.67 4 4 6 4a4 4 0 0 0 0-8c-2 0-4 1.33-6 4Z"/></svg>
                        <span>Token aktif selamanya, tanpa kedaluwarsa</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <x-dash.icon name="users" class="mt-0.5 h-4 w-4 shrink-0 text-violet-400" />
                        <span>Saldo dipakai bersama semua anggota workspace</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <x-dash.icon name="qr" class="mt-0.5 h-4 w-4 shrink-0 text-violet-400" />
                        <span>Bayar lewat QRIS dari e-wallet atau m-banking</span>
                    </li>
                    <li class="flex flex-wrap items-center gap-2.5 text-zinc-400">
                        <x-dash.icon name="wallet" class="h-4 w-4 shrink-0" />
                        <span>Transfer Virtual Account bank</span>
                        <x-dash.badge>Segera hadir</x-dash.badge>
                    </li>
                </ul>
            </section>
        </div>

        {{-- Confirm purchase --}}
        <div x-show="showConfirmModal" x-transition.opacity.duration.200ms style="display: none;"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm">
            <div class="absolute inset-0" x-on:click="showConfirmModal = false" aria-hidden="true"></div>

            <div x-show="showConfirmModal"
                x-transition:enter="transition duration-200 ease-out"
                x-transition:enter-start="translate-y-2 scale-95 opacity-0"
                x-transition:enter-end="translate-y-0 scale-100 opacity-100"
                x-transition:leave="transition duration-150 ease-in"
                x-transition:leave-start="scale-100 opacity-100"
                x-transition:leave-end="scale-95 opacity-0"
                x-trap="showConfirmModal"
                role="dialog" aria-modal="true" aria-labelledby="pricing-confirm-title"
                class="relative flex max-h-full w-full max-w-md flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                    <h2 id="pricing-confirm-title" class="lp-heading-font text-lg font-medium text-white">Konfirmasi pembelian</h2>
                    <x-dash.button variant="ghost" size="icon" icon="x" aria-label="Tutup" x-on:click="showConfirmModal = false" />
                </div>

                <div class="custom-scrollbar min-h-0 overflow-y-auto p-6">
                    <dl class="divide-y divide-white/5 rounded-xl border border-white/10 bg-white/[0.02] text-sm">
                        <div class="flex items-center justify-between gap-4 px-4 py-3">
                            <dt class="text-zinc-400">Paket</dt>
                            <dd class="font-medium text-white" x-text="selectedName"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-4 py-3">
                            <dt class="text-zinc-400">Token</dt>
                            <dd class="flex items-center gap-1.5 font-medium text-white">
                                <img src="{{ $tokenIcon }}" alt="" class="h-4 w-4 object-contain">
                                <span x-text="'+' + selectedCredits + ' token'"></span>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-4 py-3">
                            <dt class="shrink-0 text-zinc-400">Masuk ke workspace</dt>
                            <dd class="min-w-0 text-right font-medium text-white wrap-break-word">{{ $targetWorkspace?->name }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-4 py-3">
                            <dt class="text-zinc-400">Total bayar</dt>
                            <dd class="lp-heading-font text-lg font-semibold tabular-nums text-white" x-text="selectedPrice"></dd>
                        </div>
                    </dl>
                    <p class="mt-4 text-xs leading-relaxed text-zinc-400">Setelah ini kamu akan melihat kode QRIS. Token langsung masuk begitu pembayaran terverifikasi.</p>
                </div>

                <div class="flex shrink-0 justify-end gap-2 border-t border-white/5 px-6 py-4">
                    <x-dash.button x-on:click="showConfirmModal = false">Batal</x-dash.button>
                    <x-dash.button variant="primary" icon="qr" x-on:click="startPurchaseAfterConfirm()">Lanjut bayar</x-dash.button>
                </div>
            </div>
        </div>

        {{-- QRIS payment --}}
        <div x-show="showQrisModal" x-transition.opacity.duration.200ms style="display: none;"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm">
            <div class="absolute inset-0" x-on:click="cancelPurchase()" aria-hidden="true"></div>

            <div x-show="showQrisModal"
                x-transition:enter="transition duration-200 ease-out"
                x-transition:enter-start="translate-y-2 scale-95 opacity-0"
                x-transition:enter-end="translate-y-0 scale-100 opacity-100"
                x-transition:leave="transition duration-150 ease-in"
                x-transition:leave-start="scale-100 opacity-100"
                x-transition:leave-end="scale-95 opacity-0"
                x-trap="showQrisModal"
                tabindex="-1"
                role="dialog" aria-modal="true" aria-labelledby="pricing-qris-title"
                class="relative flex max-h-full w-full max-w-sm flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-white/5 px-5 py-4">
                    <div class="min-w-0">
                        <h2 id="pricing-qris-title" class="lp-heading-font text-lg font-medium text-white">Bayar dengan QRIS</h2>
                        <p class="mt-0.5 truncate text-xs text-zinc-400" x-text="selectedName + ' · ' + selectedCredits + ' token'"></p>
                    </div>
                    <x-dash.button variant="ghost" size="icon" icon="x" aria-label="Batalkan pembayaran" x-show="! isPaying" x-on:click="cancelPurchase()" />
                </div>

                <div class="custom-scrollbar min-h-0 overflow-y-auto p-5">
                    {{-- Preparing the invoice --}}
                    <div x-show="step === 'loading'" role="status" class="flex flex-col items-center gap-4 py-10 text-center">
                        <svg class="h-9 w-9 animate-spin text-violet-400" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                            <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        <div>
                            <p class="text-sm font-medium text-white">Menyiapkan kode QRIS</p>
                            <p class="mt-1 text-xs text-zinc-400">Menghubungkan ke payment gateway...</p>
                        </div>
                    </div>

                    {{-- QR code, verification and paid state --}}
                    <div x-show="step !== 'loading'" style="display: none;" class="flex flex-col gap-4">
                        <div class="flex items-baseline justify-between gap-3">
                            <span class="text-xs text-zinc-400">Total bayar</span>
                            <span class="lp-heading-font text-xl font-semibold tabular-nums text-white" x-text="selectedPrice"></span>
                        </div>

                        <div class="relative overflow-hidden rounded-xl bg-white">
                            <img x-ref="qrisImage" src="{{ $qrisImage }}" width="1136" height="1600" loading="lazy" decoding="async" alt="Kode QRIS pembayaran ideora"
                                class="mx-auto block h-auto max-h-[50dvh] w-auto max-w-full transition duration-500"
                                x-bind:class="step === 'verifying' || step === 'success' ? 'opacity-20 blur-[1px]' : ''">

                            <div x-show="step === 'verifying'" x-transition.opacity style="display: none;" class="absolute inset-0 flex items-center justify-center">
                                <svg class="h-10 w-10 animate-spin text-violet-600" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                    <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                </svg>
                            </div>

                            <div x-show="step === 'success'" x-transition.opacity style="display: none;" class="absolute inset-0 flex flex-col items-center justify-center">
                                <span class="flex h-16 w-16 items-center justify-center rounded-full bg-emerald-500 text-white shadow-lg shadow-emerald-500/30">
                                    <x-dash.icon name="check" class="h-9 w-9" stroke="3" />
                                </span>
                                <span class="mt-3 text-sm font-semibold uppercase tracking-wider text-emerald-600">Lunas</span>
                            </div>
                        </div>

                        <div class="flex flex-col items-center gap-1.5 text-center" aria-live="polite">
                            <x-dash.badge variant="amber" dot class="animate-pulse" x-show="step === 'qris'">Menunggu pembayaran</x-dash.badge>
                            <x-dash.badge variant="violet" dot class="animate-pulse" x-show="step === 'verifying'" style="display: none;">Memverifikasi pembayaran</x-dash.badge>
                            <x-dash.badge variant="emerald" dot x-show="step === 'success'" style="display: none;">Pembayaran berhasil</x-dash.badge>

                            <p x-show="step === 'qris'" class="text-xs leading-relaxed text-zinc-400">Scan kode di atas pakai aplikasi e-wallet atau m-banking kamu.</p>
                            <p x-show="step === 'verifying'" style="display: none;" class="text-xs leading-relaxed text-zinc-400">Sebentar ya, pembayaranmu sedang dicek.</p>
                            <p x-show="step === 'success'" style="display: none;" class="text-xs leading-relaxed text-emerald-300">
                                <span x-text="'+' + selectedCredits"></span> token sedang ditambahkan ke {{ $targetWorkspace?->name }}...
                            </p>
                        </div>

                        <x-dash.button x-show="step === 'qris'" :href="$qrisImage" download="ideora-QRIS.png" icon="download" class="w-full">Unduh kode QRIS</x-dash.button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
