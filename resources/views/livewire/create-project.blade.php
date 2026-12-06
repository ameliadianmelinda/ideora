{{--
    "Proyek baru" wizard: 1) app idea, 2) tech stack, 3) optional details, then generate (10 tokens).
    All UI state lives in Alpine; the Livewire properties are entangled and the generation runs through
    the generateProjectBackend method. The content is wire:ignore'd: Livewire re-renders this component
    after that call and its DOM diff would otherwise reset client-side state (e.g. lp-reveal's is-visible).
    The generating overlay and every modal are siblings at the bottom, so each one can show on its own.
    Coming back through the browser's back/forward cache after a run reloads the page, so the overlay never sticks.
--}}
<div
    x-data="{
        step: @entangle('step'),
        description: @entangle('description'),
        techOption: @entangle('techOption'),
        frontend: @entangle('frontend'),
        backend: @entangle('backend'),
        database: @entangle('database'),
        deployment: @entangle('deployment'),
        q1: @entangle('q1'),
        q2: @entangle('q2'),
        q3: @entangle('q3'),
        q4: @entangle('q4'),
        q5: @entangle('q5'),
        generating: @entangle('generating'),
        genStep: @entangle('genStep'),

        showInsufficientModal: false,
        showConfirmModal: false,
        showErrorModal: false,
        errorMessage: '',
        currentTokens: @js((int) (auth()->user()->currentWorkspace?->tokens_balance ?? 0)),

        secondsRemaining: 120,
        timerInterval: null,
        genTimers: [],
        genSteps: ['Menganalisis ide aplikasi', 'Merumuskan target & fitur PRD', 'Memetakan tech stack & arsitektur', 'Menyusun roadmap & skema database'],

        questions: [
            { key: 'q2', title: 'Seberapa besar skala aplikasinya?', options: ['Skala Kecil (MVP / Portofolio)', 'Skala Menengah (SaaS Bisnis)', 'Skala Besar (Enterprise)', 'Eksperimen / Just for Fun'] },
            { key: 'q3', title: 'Berapa budget yang siap kamu keluarkan?', options: ['Hanya Free Tier (Rp 0)', 'Budget Hemat (< Rp 200rb/bln)', 'Budget Menengah (Rp 200rb - 1jt/bln)', 'Budget Enterprise (> Rp 1jt/bln)'] },
            { key: 'q4', title: 'Siapa target pengguna utamanya?', options: ['UMKM / Toko Lokal', 'Developer / Tim Teknis', 'Karyawan Internal Kantor', 'Publik / Umum'] },
            { key: 'q5', title: 'Seberapa paham kamu soal coding?', options: ['Vibecoder (Tanpa ngoding)', 'Pemula (Bisa copy-paste)', 'Menengah (Mengerti logika)', 'Profesional (Terbiasa deploy)'] }
        ],

        q2Custom: [],
        q3Custom: [],
        q4Custom: [],
        q5Custom: [],

        frontendCustom: [],
        backendCustom: [],
        databaseCustom: [],
        deploymentCustom: [],

        customModalOpen: false,
        customModalTarget: '',
        customModalValue: '',
        customTargetLabels: { frontend: 'Frontend', backend: 'Backend', database: 'Database', deployment: 'Deployment', q2: 'skala aplikasi', q3: 'budget', q4: 'target pengguna', q5: 'level coding' },

        get descriptionLength() {
            return this.description ? this.description.trim().length : 0;
        },

        get answeredCount() {
            return ['q1', 'q2', 'q3', 'q4', 'q5'].filter(key => this.answered(key)).length;
        },

        answered(key) {
            let value = this[key];
            if (key === 'q1') return !!(value && value.trim().length);
            return !!(value && value.length);
        },

        isPicked(target, tag) {
            return !!(this[target] && this[target].includes(tag));
        },

        choicesFor(question) {
            return question.options.concat(this[question.key + 'Custom']);
        },

        formatTokens(value) {
            return Number(value || 0).toLocaleString('id-ID');
        },

        genState(index) {
            let last = this.genSteps.length - 1;
            if (index === last) return this.genStep >= last ? 'active' : 'pending';
            if (this.genStep > index) return 'done';
            return this.genStep === index ? 'active' : 'pending';
        },

        focusStep(value) {
            let title = this.$refs['stepTitle' + value];
            if (title) title.focus({ preventScroll: true });
            let card = this.$refs.wizardCard;
            if (!card) return;
            {{-- The dashboard scrolls inside the main element (below the top bar), so compare with its top edge --}}
            let scroller = card.closest('main');
            let visibleTop = scroller ? scroller.getBoundingClientRect().top : 0;
            if (card.getBoundingClientRect().top < visibleTop) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },

        addCustomTag(target) {
            this.customModalTarget = target;
            this.customModalValue = '';
            this.customModalOpen = true;
            setTimeout(function () {
                let el = document.getElementById('custom-tag-input');
                if (el) el.focus();
            }, 100);
        },

        findOption(target, text) {
            let wanted = text.toLowerCase();
            let question = this.questions.find(item => item.key === target);
            if (question) {
                return this.choicesFor(question).find(option => option.toLowerCase() === wanted) || '';
            }
            let select = document.getElementById('tech-' + target);
            let match = select ? Array.from(select.options).find(option => option.value !== '' && option.value !== 'custom' && (option.value.toLowerCase() === wanted || option.text.trim().toLowerCase() === wanted)) : null;
            return match ? match.value : '';
        },

        submitCustomTag() {
            if (this.customModalValue && this.customModalValue.trim().length !== 0) {
                let cleanVal = this.customModalValue.trim();
                let target = this.customModalTarget;
                let arrName = target + 'Custom';
                let existing = this.findOption(target, cleanVal);
                if (!existing) {
                    this[arrName].push(cleanVal);
                }
                let value = existing || cleanVal;
                if (target === 'frontend' || target === 'backend' || target === 'database' || target === 'deployment') {
                    this[target] = value;
                } else {
                    this[target] = [value];
                }
                this.customModalOpen = false;
            }
        },

        cancelCustomTag() {
            let target = this.customModalTarget;
            if (target === 'frontend' || target === 'backend' || target === 'database' || target === 'deployment') {
                this[target] = '';
            }
            this.customModalOpen = false;
        },

        toggleTag(target, tag) {
            if (!this[target]) {
                this[target] = [];
            }
            if (this[target].includes(tag)) {
                this[target] = [];
            } else {
                this[target] = [tag];
            }
        },

        skipQuestion(target) {
            if (target === 'q1') {
                this.q1 = '';
            } else {
                this[target] = [];
            }
        },

        requestGeneration() {
            if (this.generating) return;
            if (this.currentTokens < 10) {
                this.showInsufficientModal = true;
                return;
            }
            this.showConfirmModal = true;
        },

        startGeneration() {
            this.showConfirmModal = false;
            if (this.generating) return;
            if (this.currentTokens < 10) {
                this.showInsufficientModal = true;
                return;
            }
            this.stopGenerationTimers();
            this.generating = true;
            this.genStep = 0;
            this.secondsRemaining = 120;

            let self = this;
            this.timerInterval = setInterval(function () {
                if (self.secondsRemaining > 1) {
                    self.secondsRemaining--;
                }
            }, 1000);

            [[1, 1000], [2, 3000], [3, 6000], [4, 9000]].forEach(function (item) {
                self.genTimers.push(setTimeout(function () { self.genStep = item[0]; }, item[1]));
            });

            this.genTimers.push(setTimeout(function () {
                self.$wire.generateProjectBackend().then(function (result) {
                    if (result && result.success && result.slug) {
                        clearInterval(self.timerInterval);
                        window.location.href = '/dashboard/projects/' + result.slug;
                        return;
                    }
                    self.failGeneration(result && result.error ? result.error : 'Gagal menghasilkan proyek. Pastikan API Key di konfigurasi .env sudah benar.');
                }).catch(function (error) {
                    {{-- Livewire rejects on HTTP errors (e.g. a gateway timeout) and lost connections; the server may still have finished --}}
                    let code = error && error.status ? ' (kode ' + error.status + ')' : '';
                    self.failGeneration('Server nggak merespons dengan benar' + code + '. Cek dulu daftar Proyek di menu samping. Kalau proyekmu sudah muncul, kamu nggak perlu generate ulang.');
                });
            }, 2000));
        },

        failGeneration(message) {
            this.stopGenerationTimers();
            this.generating = false;
            this.genStep = 0;
            this.errorMessage = message;
            this.showErrorModal = true;
            {{-- A failed run can still have saved a project, so refresh the sidebar project list --}}
            this.$wire.$dispatch('refresh-sidebar');
        },

        stopGenerationTimers() {
            clearInterval(this.timerInterval);
            this.timerInterval = null;
            this.genTimers.forEach(function (id) { clearTimeout(id); });
            this.genTimers = [];
        }
    }"
    x-init="$watch('step', value => $nextTick(() => focusStep(value)))"
    x-on:pageshow.window="if ($event.persisted && generating) window.location.reload()"
>
    @php($selectClass = 'w-full cursor-pointer rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2 text-sm text-white [color-scheme:dark] focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20 [&_option]:bg-zinc-900 [&_option]:text-white')
    @php($emeraldIcon = asset('assets/icon-images/emerald-icon.png'))

    <div wire:ignore>
        <div class="lp-reveal grid grid-cols-1 gap-6 lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-start lg:gap-8" style="--d: .06s">

            {{-- Step indicator: progress bars on mobile, vertical list on desktop --}}
            <div class="lg:sticky lg:top-4">
                <ol aria-label="Langkah membuat proyek" class="grid grid-cols-3 gap-3 lg:grid-cols-1 lg:gap-0">
                    <li class="relative flex flex-col gap-2 lg:flex-row lg:gap-3 lg:pb-7" aria-current="step" x-bind:aria-current="step === 1 ? 'step' : null">
                        <span class="absolute bottom-1 left-3.5 top-9 hidden w-px -translate-x-1/2 bg-white/10 lg:block" x-bind:class="{ 'bg-violet-500/40': step > 1, 'bg-white/10': step <= 1 }" aria-hidden="true"></span>
                        <span class="h-1 rounded-full bg-violet-500 transition-colors lg:hidden" x-bind:class="{ 'bg-violet-500': step === 1, 'bg-violet-500/50': step > 1 }" aria-hidden="true"></span>
                        <span class="hidden h-7 w-7 shrink-0 items-center justify-center rounded-full border border-violet-500 bg-violet-600 text-xs font-semibold text-white transition-colors lg:flex" x-bind:class="{ 'border-violet-500 bg-violet-600 text-white': step === 1, 'border-violet-500/40 bg-violet-500/15 text-violet-200': step > 1 }" aria-hidden="true">
                            <span x-show="step <= 1">1</span>
                            <x-dash.icon name="check" class="h-3.5 w-3.5" stroke="2.5" x-show="step > 1" style="display: none;" />
                        </span>
                        <span class="min-w-0 lg:pt-0.5">
                            <span class="block truncate text-xs font-medium text-white transition-colors lg:text-sm" x-bind:class="{ 'text-white': step === 1, 'text-zinc-300': step > 1 }">Ide aplikasi</span>
                            <span class="mt-0.5 hidden text-xs text-zinc-400 lg:block">Deskripsi singkat</span>
                            <span class="sr-only" x-show="step > 1" style="display: none;">(selesai)</span>
                        </span>
                    </li>
                    <li class="relative flex flex-col gap-2 lg:flex-row lg:gap-3 lg:pb-7" x-bind:aria-current="step === 2 ? 'step' : null">
                        <span class="absolute bottom-1 left-3.5 top-9 hidden w-px -translate-x-1/2 bg-white/10 lg:block" x-bind:class="{ 'bg-violet-500/40': step > 2, 'bg-white/10': step <= 2 }" aria-hidden="true"></span>
                        <span class="h-1 rounded-full bg-white/10 transition-colors lg:hidden" x-bind:class="{ 'bg-violet-500': step === 2, 'bg-violet-500/50': step > 2, 'bg-white/10': step < 2 }" aria-hidden="true"></span>
                        <span class="hidden h-7 w-7 shrink-0 items-center justify-center rounded-full border border-white/10 bg-white/[0.03] text-xs font-semibold text-zinc-500 transition-colors lg:flex" x-bind:class="{ 'border-violet-500 bg-violet-600 text-white': step === 2, 'border-violet-500/40 bg-violet-500/15 text-violet-200': step > 2, 'border-white/10 bg-white/[0.03] text-zinc-500': step < 2 }" aria-hidden="true">
                            <span x-show="step <= 2">2</span>
                            <x-dash.icon name="check" class="h-3.5 w-3.5" stroke="2.5" x-show="step > 2" style="display: none;" />
                        </span>
                        <span class="min-w-0 lg:pt-0.5">
                            <span class="block truncate text-xs font-medium text-zinc-400 transition-colors lg:text-sm" x-bind:class="{ 'text-white': step === 2, 'text-zinc-300': step > 2, 'text-zinc-400': step < 2 }">Tech stack</span>
                            <span class="mt-0.5 hidden text-xs text-zinc-400 lg:block">AI atau pilih sendiri</span>
                            <span class="sr-only" x-show="step > 2" style="display: none;">(selesai)</span>
                        </span>
                    </li>
                    <li class="relative flex flex-col gap-2 lg:flex-row lg:gap-3" x-bind:aria-current="step === 3 ? 'step' : null">
                        <span class="h-1 rounded-full bg-white/10 transition-colors lg:hidden" x-bind:class="{ 'bg-violet-500': step === 3, 'bg-white/10': step < 3 }" aria-hidden="true"></span>
                        <span class="hidden h-7 w-7 shrink-0 items-center justify-center rounded-full border border-white/10 bg-white/[0.03] text-xs font-semibold text-zinc-500 transition-colors lg:flex" x-bind:class="{ 'border-violet-500 bg-violet-600 text-white': step === 3, 'border-white/10 bg-white/[0.03] text-zinc-500': step < 3 }" aria-hidden="true">3</span>
                        <span class="min-w-0 lg:pt-0.5">
                            <span class="block truncate text-xs font-medium text-zinc-400 transition-colors lg:text-sm" x-bind:class="{ 'text-white': step === 3, 'text-zinc-400': step < 3 }">Detail</span>
                            <span class="mt-0.5 hidden text-xs text-zinc-400 lg:block">5 pertanyaan opsional</span>
                        </span>
                    </li>
                </ol>
            </div>

            <div class="flex min-w-0 flex-col gap-4">
                {{-- Early heads-up when the workspace can't afford a generation yet --}}
                <div x-show="currentTokens < 10" style="display: none;" class="flex items-start gap-3 rounded-xl border border-amber-500/20 bg-amber-500/[0.06] px-4 py-3">
                    <x-dash.icon name="alert" class="mt-0.5 h-4 w-4 shrink-0 text-amber-300" />
                    <p class="text-xs leading-relaxed text-amber-100/80 sm:text-sm">
                        Saldo token kamu tinggal <strong class="font-medium text-amber-200" x-text="formatTokens(currentTokens)"></strong>, padahal generate proyek butuh 10 token.
                        <a href="/dashboard/pricing" wire:navigate class="font-medium text-amber-200 underline decoration-amber-200/40 underline-offset-2 transition hover:text-white">Top up dulu</a> biar isianmu nggak sia-sia.
                    </p>
                </div>

                <section x-ref="wizardCard" aria-label="Formulir proyek baru" class="scroll-mt-6 overflow-hidden rounded-2xl border border-white/10 bg-white/[0.02]">

                    {{-- STEP 1: app idea --}}
                    <div x-show="step === 1" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
                        <div class="border-b border-white/5 px-5 py-4 sm:px-6">
                            <h2 x-ref="stepTitle1" tabindex="-1" class="lp-heading-font text-base font-medium text-white sm:text-lg">Apa yang mau kamu buat?</h2>
                            <p class="mt-0.5 text-xs text-zinc-400">Ceritakan idemu pakai bahasa sehari-hari, nggak perlu teknis.</p>
                        </div>
                        <div class="p-5 sm:p-6">
                            <label for="project-description" class="mb-1.5 block text-xs font-medium text-zinc-300">Ide aplikasi</label>
                            <textarea
                                id="project-description"
                                x-model="description"
                                rows="8"
                                aria-describedby="project-description-hint"
                                placeholder="Contoh: Aplikasi pencatat keuangan harian. Pengguna cukup foto struk belanja, lalu AI otomatis mengelompokkan transaksinya dan kasih ringkasan budget bulanan."
                                class="custom-scrollbar block w-full resize-y rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2.5 text-sm leading-relaxed text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20"
                            ></textarea>
                            <div class="mt-2 flex items-start justify-between gap-4 text-xs">
                                <p id="project-description-hint" class="leading-relaxed text-zinc-400">Minimal 10 karakter. Sebut siapa penggunanya, masalah yang mau diselesaikan, dan fitur utamanya.</p>
                                <span class="shrink-0 tabular-nums text-zinc-400"><span x-text="descriptionLength">0</span> karakter</span>
                            </div>
                        </div>
                    </div>

                    {{-- STEP 2: tech stack --}}
                    <div x-show="step === 2" style="display: none;" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
                        <div class="border-b border-white/5 px-5 py-4 sm:px-6">
                            <h2 x-ref="stepTitle2" tabindex="-1" class="lp-heading-font text-base font-medium text-white sm:text-lg">Mau pakai teknologi apa?</h2>
                            <p class="mt-0.5 text-xs text-zinc-400">Biarkan AI memilihkan, atau tentukan sendiri tech stack-nya.</p>
                        </div>
                        <div class="space-y-6 p-5 sm:p-6">
                            <fieldset>
                                <legend class="sr-only">Cara menentukan tech stack</legend>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <label class="relative flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-violet-500/40" x-bind:class="techOption === 'ai' ? 'border-violet-500/50 bg-violet-500/[0.08]' : 'border-white/10 bg-white/[0.02] hover:border-white/20 hover:bg-white/[0.04]'">
                                        <input type="radio" name="tech_option" value="ai" x-model="techOption" class="sr-only">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border transition" x-bind:class="techOption === 'ai' ? 'border-violet-500/40 bg-violet-500/15 text-violet-200' : 'border-white/10 bg-white/[0.04] text-zinc-400'">
                                            <x-dash.icon name="sparkles" class="h-4 w-4" />
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm font-medium text-white">Biarkan AI pilih</span>
                                            <span class="mt-1 block text-xs leading-relaxed text-zinc-400">AI memilihkan stack yang paling cocok dan ramah pemula untuk idemu.</span>
                                        </span>
                                        <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border transition" x-bind:class="techOption === 'ai' ? 'border-violet-400 bg-violet-500' : 'border-white/20'" aria-hidden="true">
                                            <span class="h-1.5 w-1.5 rounded-full bg-white" x-show="techOption === 'ai'"></span>
                                        </span>
                                    </label>
                                    <label class="relative flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-violet-500/40" x-bind:class="techOption === 'manual' ? 'border-violet-500/50 bg-violet-500/[0.08]' : 'border-white/10 bg-white/[0.02] hover:border-white/20 hover:bg-white/[0.04]'">
                                        <input type="radio" name="tech_option" value="manual" x-model="techOption" class="sr-only">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border transition" x-bind:class="techOption === 'manual' ? 'border-violet-500/40 bg-violet-500/15 text-violet-200' : 'border-white/10 bg-white/[0.04] text-zinc-400'">
                                            <x-dash.icon name="settings" class="h-4 w-4" />
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm font-medium text-white">Pilih sendiri</span>
                                            <span class="mt-1 block text-xs leading-relaxed text-zinc-400">Tentukan sendiri frontend, backend, database, dan deployment-nya.</span>
                                        </span>
                                        <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border transition" x-bind:class="techOption === 'manual' ? 'border-violet-400 bg-violet-500' : 'border-white/20'" aria-hidden="true">
                                            <span class="h-1.5 w-1.5 rounded-full bg-white" x-show="techOption === 'manual'"></span>
                                        </span>
                                    </label>
                                </div>
                            </fieldset>

                            <div x-show="techOption === 'manual'" style="display: none;" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-4 border-t border-white/5 pt-6">
                                <p class="text-xs text-zinc-400">Kosongkan yang belum yakin, nanti AI yang memilihkan.</p>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="tech-frontend" class="mb-1.5 flex items-center gap-1.5 text-xs font-medium text-zinc-300">
                                            <x-dash.icon name="palette" class="h-3.5 w-3.5 text-zinc-500" />
                                            Frontend <span class="font-normal text-zinc-400">· Tampilan &amp; UI</span>
                                        </label>
                                        <select id="tech-frontend" x-model="frontend" @change="if ($event.target.value === 'custom') { addCustomTag('frontend') }" class="{{ $selectClass }}">
                                            <option value="">Biar AI yang pilih</option>
                                            <option value="Tailwind CSS">Tailwind CSS</option>
                                            <option value="React.js">React.js</option>
                                            <option value="Vue.js">Vue.js</option>
                                            <option value="Svelte">Svelte</option>
                                            <option value="Next.js">Next.js</option>
                                            <option value="Astro">Astro</option>
                                            <template x-for="opt in frontendCustom">
                                                <option :value="opt" x-text="opt"></option>
                                            </template>
                                            <option value="custom">+ Lainnya…</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="tech-backend" class="mb-1.5 flex items-center gap-1.5 text-xs font-medium text-zinc-300">
                                            <x-dash.icon name="cpu" class="h-3.5 w-3.5 text-zinc-500" />
                                            Backend <span class="font-normal text-zinc-400">· Logika &amp; API</span>
                                        </label>
                                        <select id="tech-backend" x-model="backend" @change="if ($event.target.value === 'custom') { addCustomTag('backend') }" class="{{ $selectClass }}">
                                            <option value="">Biar AI yang pilih</option>
                                            <option value="Laravel">Laravel</option>
                                            <option value="Node.js">Node.js (Express)</option>
                                            <option value="Go">Go (Golang)</option>
                                            <option value="Django">Django (Python)</option>
                                            <option value="FastAPI">FastAPI</option>
                                            <template x-for="opt in backendCustom">
                                                <option :value="opt" x-text="opt"></option>
                                            </template>
                                            <option value="custom">+ Lainnya…</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="tech-database" class="mb-1.5 flex items-center gap-1.5 text-xs font-medium text-zinc-300">
                                            <x-dash.icon name="database" class="h-3.5 w-3.5 text-zinc-500" />
                                            Database <span class="font-normal text-zinc-400">· Penyimpanan data</span>
                                        </label>
                                        <select id="tech-database" x-model="database" @change="if ($event.target.value === 'custom') { addCustomTag('database') }" class="{{ $selectClass }}">
                                            <option value="">Biar AI yang pilih</option>
                                            <option value="PostgreSQL">PostgreSQL</option>
                                            <option value="MySQL">MySQL</option>
                                            <option value="SQLite">SQLite</option>
                                            <option value="MongoDB">MongoDB</option>
                                            <option value="Redis">Redis</option>
                                            <template x-for="opt in databaseCustom">
                                                <option :value="opt" x-text="opt"></option>
                                            </template>
                                            <option value="custom">+ Lainnya…</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="tech-deployment" class="mb-1.5 flex items-center gap-1.5 text-xs font-medium text-zinc-300">
                                            <x-dash.icon name="send" class="h-3.5 w-3.5 text-zinc-500" />
                                            Deployment <span class="font-normal text-zinc-400">· Hosting &amp; server</span>
                                        </label>
                                        <select id="tech-deployment" x-model="deployment" @change="if ($event.target.value === 'custom') { addCustomTag('deployment') }" class="{{ $selectClass }}">
                                            <option value="">Biar AI yang pilih</option>
                                            <option value="Vercel">Vercel</option>
                                            <option value="Railway">Railway</option>
                                            <option value="Heroku">Heroku</option>
                                            <option value="AWS">AWS</option>
                                            <option value="DigitalOcean">DigitalOcean</option>
                                            <template x-for="opt in deploymentCustom">
                                                <option :value="opt" x-text="opt"></option>
                                            </template>
                                            <option value="custom">+ Lainnya…</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- STEP 3: optional refinement questions --}}
                    <div x-show="step === 3" style="display: none;" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
                        <div class="flex items-start justify-between gap-4 border-b border-white/5 px-5 py-4 sm:px-6">
                            <div class="min-w-0">
                                <h2 x-ref="stepTitle3" tabindex="-1" class="lp-heading-font text-base font-medium text-white sm:text-lg">Sedikit detail lagi</h2>
                                <p class="mt-0.5 text-xs text-zinc-400">Semua opsional. Jawab yang kamu tahu saja, biar PRD-nya makin pas.</p>
                            </div>
                            <x-dash.badge class="mt-0.5 shrink-0"><span class="tabular-nums" x-text="answeredCount">0</span>/5 terjawab</x-dash.badge>
                        </div>

                        <div class="divide-y divide-white/5">
                            <div class="space-y-3 px-5 py-5 sm:px-6">
                                <div class="flex items-start justify-between gap-3">
                                    <label for="q1-answer" class="text-sm font-medium leading-relaxed text-white"><span class="mr-1 tabular-nums text-zinc-400">1.</span>Siapa yang terbantu dengan aplikasi ini? Bagaimana mereka mengatasi masalahnya selama ini?</label>
                                    <button type="button" x-show="answered('q1')" style="display: none;" @click="skipQuestion('q1')" class="inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-xs text-zinc-400 transition hover:bg-white/[0.05] hover:text-white">
                                        <x-dash.icon name="x" class="h-3 w-3" />
                                        Kosongkan<span class="sr-only"> jawaban nomor 1</span>
                                    </button>
                                </div>
                                <textarea
                                    id="q1-answer"
                                    x-model="q1"
                                    rows="3"
                                    placeholder="Contoh: Pemilik warung masih mencatat utang pelanggan di buku tulis, jadi sering lupa siapa yang belum bayar."
                                    class="custom-scrollbar block w-full resize-y rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2 text-sm leading-relaxed text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20"
                                ></textarea>
                            </div>

                            <template x-for="(question, index) in questions">
                                <div role="group" x-bind:aria-labelledby="question.key + '-title'" class="space-y-3 px-5 py-5 sm:px-6">
                                    <div class="flex items-start justify-between gap-3">
                                        <p x-bind:id="question.key + '-title'" class="text-sm font-medium leading-relaxed text-white">
                                            <span class="mr-1 tabular-nums text-zinc-400" x-text="(index + 2) + '.'"></span><span x-text="question.title"></span>
                                        </p>
                                        <button type="button" x-show="answered(question.key)" @click="skipQuestion(question.key)" class="inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-xs text-zinc-400 transition hover:bg-white/[0.05] hover:text-white">
                                            <x-dash.icon name="x" class="h-3 w-3" />
                                            Kosongkan<span class="sr-only" x-text="' jawaban nomor ' + (index + 2)"></span>
                                        </button>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <template x-for="tag in choicesFor(question)">
                                            <button
                                                type="button"
                                                @click="toggleTag(question.key, tag)"
                                                x-bind:aria-pressed="isPicked(question.key, tag)"
                                                class="inline-flex max-w-full items-center gap-1.5 rounded-full border px-3 py-1.5 text-left text-xs font-medium transition"
                                                x-bind:class="isPicked(question.key, tag) ? 'border-violet-500/50 bg-violet-500/15 text-violet-100' : 'border-white/10 bg-white/[0.03] text-zinc-400 hover:border-white/20 hover:text-white'"
                                            >
                                                <x-dash.icon name="check" class="h-3 w-3 shrink-0" stroke="2.5" x-show="isPicked(question.key, tag)" />
                                                <span class="break-words" x-text="tag"></span>
                                            </button>
                                        </template>
                                        <button type="button" @click="addCustomTag(question.key)" class="inline-flex items-center gap-1 rounded-full border border-dashed border-white/15 px-3 py-1.5 text-xs font-medium text-zinc-400 transition hover:border-violet-500/40 hover:text-violet-200">
                                            <x-dash.icon name="plus" class="h-3 w-3" />
                                            Lainnya
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Navigation (shared by all steps) --}}
                    <div class="flex flex-col-reverse gap-2 border-t border-white/5 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div x-show="step !== 1" style="display: none;">
                            <x-dash.button variant="ghost" icon="arrow-left" class="w-full sm:w-auto" x-on:click="step = step - 1">Kembali</x-dash.button>
                        </div>
                        <div class="flex flex-col sm:ml-auto sm:flex-row sm:items-center">
                            <x-dash.button variant="primary" icon-right="arrow-right" class="w-full sm:w-auto" x-show="step === 1" x-on:click="step = 2" x-bind:disabled="descriptionLength < 10" disabled>Lanjut</x-dash.button>
                            <x-dash.button variant="primary" icon-right="arrow-right" class="w-full sm:w-auto" x-show="step === 2" x-on:click="step = 3" style="display: none;">Lanjut</x-dash.button>
                            <x-dash.button variant="primary" icon="sparkles" class="w-full sm:w-auto" x-show="step === 3" x-on:click="requestGeneration()" x-bind:disabled="generating" style="display: none;">
                                Generate PRD
                                <span class="inline-flex items-center gap-1 rounded-md bg-black/25 px-1.5 py-0.5 text-[11px] font-semibold">
                                    <img src="{{ $emeraldIcon }}" alt="" class="h-3.5 w-3.5 object-contain">
                                    10 token
                                </span>
                            </x-dash.button>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        {{-- GENERATING OVERLAY --}}
        <div
            x-show="generating"
            x-trap.inert="generating"
            x-transition.opacity.duration.300ms
            tabindex="-1"
            role="dialog"
            aria-modal="true"
            aria-labelledby="generating-title"
            aria-describedby="generating-description"
            class="fixed inset-0 z-50 overflow-y-auto overflow-x-hidden bg-zinc-950/95 backdrop-blur-sm"
            style="display: none; outline: none;"
        >
            <div class="flex min-h-full items-center justify-center p-6">
                <div class="relative w-full max-w-md text-center">
                    <div class="lp-aurora pointer-events-none absolute -top-40 left-1/2 -z-10 h-80 w-[40rem] max-w-none -translate-x-1/2 rounded-full" aria-hidden="true"></div>

                    <div class="relative mx-auto mb-6 flex h-14 w-14 items-center justify-center text-violet-300" aria-hidden="true">
                        <span class="absolute inset-0 rounded-full border-2 border-white/10"></span>
                        <span class="absolute inset-0 animate-spin rounded-full border-2 border-transparent border-t-violet-400"></span>
                        <x-dash.icon name="sparkles" class="h-5 w-5" />
                    </div>

                    <h2 id="generating-title" class="lp-heading-font text-xl font-medium text-white sm:text-2xl">AI lagi menyusun proyekmu</h2>
                    <p id="generating-description" class="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-zinc-400">PRD, tech stack, roadmap, dan skema database sedang dibuat. Jangan tutup halaman ini, ya.</p>
                    <p class="mt-4 inline-flex items-center gap-1.5 rounded-full border border-violet-500/20 bg-violet-500/10 px-3 py-1 text-xs font-medium text-violet-200">
                        <x-dash.icon name="clock" class="h-3.5 w-3.5" />
                        <span class="tabular-nums" x-text="secondsRemaining > 1 ? 'Sekitar ' + secondsRemaining + ' detik lagi' : 'Sebentar lagi selesai…'"></span>
                    </p>

                    <ol class="mt-8 space-y-3.5 rounded-2xl border border-white/10 bg-white/[0.02] p-5 text-left">
                        <template x-for="(label, index) in genSteps">
                            <li class="flex items-center gap-3">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full border transition-colors" x-bind:class="genState(index) === 'done' ? 'border-violet-500/40 bg-violet-500/15 text-violet-200' : (genState(index) === 'active' ? 'border-transparent text-violet-300' : 'border-white/10 text-zinc-600')" aria-hidden="true">
                                    <x-dash.icon name="check" class="h-3.5 w-3.5" stroke="2.5" x-show="genState(index) === 'done'" />
                                    <span x-show="genState(index) === 'active'" class="h-4 w-4 animate-spin rounded-full border-2 border-violet-400/25 border-t-violet-300"></span>
                                    <span x-show="genState(index) === 'pending'" class="h-1.5 w-1.5 rounded-full bg-zinc-600"></span>
                                </span>
                                <span class="text-sm transition-colors" x-bind:class="genState(index) === 'pending' ? 'text-zinc-400' : (genState(index) === 'active' ? 'text-white' : 'text-zinc-300')" x-text="label"></span>
                            </li>
                        </template>
                    </ol>
                    <p class="sr-only" aria-live="polite" x-text="generating ? genSteps[Math.min(genStep, genSteps.length - 1)] : ''"></p>
                </div>
            </div>
        </div>

        {{-- CONFIRM GENERATE MODAL (spends 10 tokens) --}}
        <div
            x-show="showConfirmModal"
            x-transition.opacity.duration.150ms
            x-on:keydown.escape.window="if (showConfirmModal) showConfirmModal = false"
            class="fixed inset-0 z-50 flex overflow-y-auto bg-black/70 p-4 backdrop-blur-sm"
            style="display: none;"
        >
            <div class="fixed inset-0" @click="showConfirmModal = false" aria-hidden="true"></div>
            <div x-trap.inert="showConfirmModal" role="dialog" aria-modal="true" aria-labelledby="confirm-generate-title" class="relative m-auto w-full max-w-lg overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
                <div class="flex items-center justify-between gap-4 border-b border-white/5 px-6 py-4">
                    <h2 id="confirm-generate-title" class="lp-heading-font text-lg font-medium text-white">Generate proyek sekarang?</h2>
                    <x-dash.button variant="ghost" size="icon" aria-label="Tutup" x-on:click="showConfirmModal = false"><x-dash.icon name="x" class="h-4 w-4" /></x-dash.button>
                </div>
                <div class="space-y-4 p-6">
                    <p class="text-sm leading-relaxed text-zinc-400">AI akan menyusun PRD, tech stack, roadmap, skema database, dan estimasi biaya dari jawabanmu. Biasanya butuh sekitar 1–2 menit.</p>
                    <dl class="divide-y divide-white/5 rounded-xl border border-white/10 bg-white/[0.02] text-sm">
                        <div class="flex items-center justify-between gap-4 px-4 py-3">
                            <dt class="text-zinc-400">Biaya</dt>
                            <dd class="inline-flex items-center gap-1.5 font-medium text-white">
                                <img src="{{ $emeraldIcon }}" alt="" class="h-4 w-4 object-contain">
                                10 token
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-4 py-3">
                            <dt class="text-zinc-400">Saldo kamu</dt>
                            <dd class="tabular-nums text-zinc-300">
                                <span x-text="formatTokens(currentTokens)"></span>
                                <span aria-hidden="true">→</span><span class="sr-only">menjadi</span>
                                <span class="font-medium text-white" x-text="formatTokens(currentTokens - 10)"></span> token
                            </dd>
                        </div>
                    </dl>
                </div>
                <div class="flex justify-end gap-2 border-t border-white/5 px-6 py-4">
                    <x-dash.button variant="secondary" x-on:click="showConfirmModal = false">Batal</x-dash.button>
                    <x-dash.button variant="primary" icon="sparkles" x-on:click="startGeneration()">Ya, generate</x-dash.button>
                </div>
            </div>
        </div>

        {{-- INSUFFICIENT TOKENS MODAL --}}
        <div
            x-show="showInsufficientModal"
            x-transition.opacity.duration.150ms
            x-on:keydown.escape.window="if (showInsufficientModal) showInsufficientModal = false"
            class="fixed inset-0 z-50 flex overflow-y-auto bg-black/70 p-4 backdrop-blur-sm"
            style="display: none;"
        >
            <div class="fixed inset-0" @click="showInsufficientModal = false" aria-hidden="true"></div>
            <div x-trap.inert="showInsufficientModal" role="dialog" aria-modal="true" aria-labelledby="insufficient-title" class="relative m-auto w-full max-w-lg overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
                <div class="flex items-center justify-between gap-4 border-b border-white/5 px-6 py-4">
                    <h2 id="insufficient-title" class="lp-heading-font text-lg font-medium text-white">Token kamu belum cukup</h2>
                    <x-dash.button variant="ghost" size="icon" aria-label="Tutup" x-on:click="showInsufficientModal = false"><x-dash.icon name="x" class="h-4 w-4" /></x-dash.button>
                </div>
                <div class="flex gap-4 p-6">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-emerald-500/20 bg-emerald-500/10">
                        <img src="{{ $emeraldIcon }}" alt="" class="h-5 w-5 object-contain">
                    </span>
                    <div class="min-w-0 space-y-1.5">
                        <p class="text-sm leading-relaxed text-zinc-300">
                            Bikin proyek baru butuh <strong class="font-medium text-white">10 token</strong>, sedangkan saldo workspace kamu sekarang
                            <strong class="font-medium text-emerald-300"><span x-text="formatTokens(currentTokens)"></span> token</strong>.
                        </p>
                        <p class="text-xs leading-relaxed text-zinc-400">Top up dulu, lalu generate lagi, ya.</p>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-white/5 px-6 py-4">
                    <x-dash.button variant="secondary" x-on:click="showInsufficientModal = false">Tutup</x-dash.button>
                    <x-dash.button variant="primary" icon="gem" href="/dashboard/pricing" wire:navigate>Top up token</x-dash.button>
                </div>
            </div>
        </div>

        {{-- CUSTOM OPTION MODAL ("+ Lainnya" on tech selects and question chips) --}}
        <div
            x-show="customModalOpen"
            x-transition.opacity.duration.150ms
            x-on:keydown.escape.window="if (customModalOpen) cancelCustomTag()"
            class="fixed inset-0 z-50 flex overflow-y-auto bg-black/70 p-4 backdrop-blur-sm"
            style="display: none;"
        >
            <div class="fixed inset-0" @click="cancelCustomTag()" aria-hidden="true"></div>
            <div x-trap.inert="customModalOpen" role="dialog" aria-modal="true" aria-labelledby="custom-tag-title" class="relative m-auto w-full max-w-lg overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
                <div class="flex items-center justify-between gap-4 border-b border-white/5 px-6 py-4">
                    <div class="min-w-0">
                        <h2 id="custom-tag-title" class="lp-heading-font text-lg font-medium text-white">Tambah opsi lain</h2>
                        <p class="mt-0.5 text-xs text-zinc-400">Untuk <span class="text-zinc-300" x-text="customTargetLabels[customModalTarget] || 'pertanyaan ini'"></span></p>
                    </div>
                    <x-dash.button variant="ghost" size="icon" aria-label="Tutup" x-on:click="cancelCustomTag()"><x-dash.icon name="x" class="h-4 w-4" /></x-dash.button>
                </div>
                <div class="p-6">
                    <label for="custom-tag-input" class="mb-1.5 block text-xs font-medium text-zinc-300">Nama opsi</label>
                    <input
                        type="text"
                        id="custom-tag-input"
                        x-model="customModalValue"
                        @keydown.enter.prevent="submitCustomTag()"
                        placeholder="Ketik pilihanmu sendiri"
                        autocomplete="off"
                        autofocus
                        class="w-full rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20"
                    >
                </div>
                <div class="flex justify-end gap-2 border-t border-white/5 px-6 py-4">
                    <x-dash.button variant="secondary" x-on:click="cancelCustomTag()">Batal</x-dash.button>
                    <x-dash.button variant="primary" icon="plus" x-on:click="submitCustomTag()" x-bind:disabled="!customModalValue || customModalValue.trim().length === 0">Tambah</x-dash.button>
                </div>
            </div>
        </div>

        {{-- ERROR MODAL --}}
        <div
            x-show="showErrorModal"
            x-transition.opacity.duration.150ms
            x-on:keydown.escape.window="if (showErrorModal) showErrorModal = false"
            class="fixed inset-0 z-50 flex overflow-y-auto bg-black/70 p-4 backdrop-blur-sm"
            style="display: none;"
        >
            <div class="fixed inset-0" @click="showErrorModal = false" aria-hidden="true"></div>
            <div x-trap.inert="showErrorModal" role="alertdialog" aria-modal="true" aria-labelledby="error-modal-title" aria-describedby="error-modal-message" class="relative m-auto w-full max-w-lg overflow-hidden rounded-2xl border border-red-500/20 bg-[#100f1b] shadow-2xl">
                <div class="flex items-center justify-between gap-4 border-b border-white/5 px-6 py-4">
                    <h2 id="error-modal-title" class="lp-heading-font text-lg font-medium text-white">Proyek gagal dibuat</h2>
                    <x-dash.button variant="ghost" size="icon" aria-label="Tutup" x-on:click="showErrorModal = false"><x-dash.icon name="x" class="h-4 w-4" /></x-dash.button>
                </div>
                <div class="flex gap-4 p-6">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-red-500/20 bg-red-500/10 text-red-300">
                        <x-dash.icon name="alert" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0 space-y-1.5">
                        <p id="error-modal-message" class="custom-scrollbar max-h-48 overflow-y-auto break-words text-sm leading-relaxed text-zinc-300" x-text="errorMessage"></p>
                        <p class="text-xs leading-relaxed text-zinc-400">Tenang, isianmu masih ada, jadi kamu bisa coba generate lagi.</p>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-white/5 px-6 py-4">
                    <x-dash.button variant="primary" x-on:click="showErrorModal = false">Tutup</x-dash.button>
                </div>
            </div>
        </div>
    </div>
</div>
