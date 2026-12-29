@extends('layouts.dashboard')

@section('title', 'Token & harga')
@section('page_title', 'Token & harga')

@section('content')
    @php
        $authUser = auth()->user();
        $targetWorkspace = $authUser->currentWorkspace;
        $tokenBalance = (int) ($targetWorkspace->tokens_balance ?? 0);
        $hasOtherWorkspaces = $authUser->workspaces->count() > 1;
        $newCost = 10; // tokens for a new project
        $editCost = \App\Services\ProjectStudio::EDIT_COST;
        $tokenIcon = asset('assets/icon-images/emerald-icon.png');

        // Keys, prices and token amounts must match config/midtrans.php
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

        // Newest QR that is not paid yet, as far as the app knows. A QR lasts minutes, so a week back is plenty
        $openPayment = \App\Models\Payment::where('user_id', $authUser->id)->where('status', 'pending')
            ->where('expires_at', '>', now()->subWeek())->latest('id')->first();
    @endphp

    {{-- Checkout: confirm modal -> payment.store asks Midtrans for a QR code and opens the payment page --}}
    <div class="lp-body mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6"
        x-data="{
            showConfirmModal: false,
            busy: false,
            selectedPackage: '',
            selectedPrice: '',
            selectedCredits: '',
            currentForm: null,
            packNames: @js($packNames),

            // The QR page may have been closed right after paying: ask once, and show the new balance if it was paid
            async init() {
                const url = @js($openPayment ? route('payment.status', $openPayment) : null);
                if (! url) return;
                try {
                    const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    const { status } = await response.json();
                    if (status === 'settlement' && ! this.busy) window.location.reload();
                } catch (e) {
                    // No connection: the next visit asks again
                }
            },

            get selectedName() {
                return this.packNames[this.selectedPackage] || this.selectedPackage;
            },

            confirmPurchase(packageKey, price, credits, formElement) {
                this.selectedPackage = packageKey;
                this.selectedPrice = price;
                this.selectedCredits = credits;
                this.currentForm = formElement;
                this.showConfirmModal = true;
            },

            // Midtrans needs a moment to make the QR code, so the button shows that it is working
            pay() {
                if (! this.currentForm || this.busy) return;
                this.busy = true;
                this.currentForm.submit();
            },

            closeConfirm() {
                if (this.busy) window.stop(); // Cancelled while the payment page was loading
                this.busy = false;
                this.showConfirmModal = false;
            },
        }"
        x-on:keydown.escape.window="closeConfirm()"
        x-on:pageshow.window="if ($event.persisted) { busy = false; showConfirmModal = false }">

        <div class="@container relative isolate flex flex-col gap-8">
            {{-- Very subtle ambient light behind the header (same as Beranda) --}}
            <div class="pointer-events-none absolute inset-x-0 -top-10 -z-10 h-80 overflow-hidden" aria-hidden="true">
                <div class="lp-aurora absolute -top-28 left-1/3 h-80 w-[44rem] max-w-none -translate-x-1/2 rounded-full"></div>
            </div>

            <x-dash.page-header title="Top up token" :description="'Pilih paket yang pas buat kamu. Proyek baru memakai ' . $newCost . ' token, perubahan lewat chat ' . $editCost . ' token.'" />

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
                                    <span class="text-xs text-zinc-400">Cukup untuk {{ intdiv($pack['tokens'], $newCost) }} proyek baru atau {{ intdiv($pack['tokens'], $editCost) }} perubahan</span>
                                </div>
                            </div>

                            <form method="POST" action="{{ route('payment.store') }}" class="mt-auto"
                                x-on:submit.prevent="confirmPurchase(@js($pack['key']), @js($pack['price']), @js($pack['tokens']), $el)">
                                @csrf
                                <input type="hidden" name="package" value="{{ $pack['key'] }}">
                                <input type="hidden" name="workspace_id" value="{{ $targetWorkspace?->id }}">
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
            <div class="absolute inset-0" x-on:click="closeConfirm()" aria-hidden="true"></div>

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
                    <x-dash.button x-on:click="closeConfirm()">Batal</x-dash.button>
                    <x-dash.button variant="primary" icon="qr" x-bind:disabled="busy" x-on:click="pay()"><span x-text="busy ? 'Menyiapkan QR...' : 'Lanjut bayar'">Lanjut bayar</span></x-dash.button>
                </div>
            </div>
        </div>
    </div>
@endsection
