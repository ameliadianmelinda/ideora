@php
    // Project studio: chat with the AI on the left, the generated result on the right.
    // Extra view data comes from ProjectDetail::render(): $messages, $screens, $uiCost, $editCost,
    // $recommendedPlatform and $tokenBalance (balance of the project's workspace).
    $techStacks = $project->techStacks;
    $roadmaps = $project->roadmaps->values();
    $milestones = $project->milestones->values();
    // Work plan: tasks grouped per milestone, "Memblokir" links and totals (older projects: a numbered list)
    $plan = \App\Services\WorkPlan::overview($milestones, $roadmaps);
    $hoursLabel = fn ($hours) => \App\Services\WorkPlan::formatHours((float) $hours, 'id');
    $taskHeading = $plan['milestone_count'] > 0 ? 'h4' : 'h3';
    $planStats = array_values(array_filter([
        $plan['milestone_count'] > 0 ? ['Milestone', $plan['milestone_count']] : null,
        ['Task', $plan['task_count']],
        $plan['total_hours'] > 0 ? ['Jam kerja', $hoursLabel($plan['total_hours'])] : null,
        $plan['total_days'] > 0 ? ['Hari kerja', '±' . $plan['total_days']] : null,
        ['Prioritas tinggi', $plan['high_count']],
    ]));
    $dbSchemas = $project->dbSchemas;
    $oneTimeCosts = $project->costs->where('type', 'one_time');
    $recurringCosts = $project->costs->where('type', 'recurring');
    $firstDeploymentCost = (float) ($project->first_deployment_cost ?? 0);
    $hasPrd = filled($project->prd_markdown);
    $updatedLabel = $project->updated_at?->copy()->locale('id')->diffForHumans();

    // The PRD is rendered as Markdown. Raw HTML in it is escaped and unsafe links are dropped.
    $prdHtml = $hasPrd
        ? \Illuminate\Support\Str::markdown($project->prd_markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false])
        : '';
    // Tables scroll sideways on phones; ID cells (FR-01, NFR-01, T-01, M1) never wrap. Only our own
    // wrapper and class are added: raw HTML from the AI was already escaped above.
    if ($prdHtml !== '') {
        $prdHtml = str_replace(['<table>', '</table>'], ['<div class="lp-prose-table"><table>', '</table></div>'], $prdHtml);
        $prdHtml = preg_replace('#<td((?:\s[^>]*)?)>(\s*(?:N?FR|T|US)-\d+\s*|\s*M\d+\s*)</td>#', '<td class="lp-prose-id"$1>$2</td>', $prdHtml) ?? $prdHtml;
    }

    $contextFilename = $project->slug . '-ai-context.md';
    $shareUrl = url('/shared/project/' . $project->slug);
    // First command for a coding agent, shown in the "Ekspor ke AI" tab with a copy button
    $agentPrompt = 'Baca file ' . $contextFilename . ' terlebih dahulu, lalu kerjakan task pertama pada roadmap.';

    $tabs = [
        ['id' => 'prd', 'label' => 'PRD', 'count' => null],
        ['id' => 'ui', 'label' => 'Tampilan', 'count' => $screens->count() ?: null],
        ['id' => 'techstack', 'label' => 'Tech stack', 'count' => $techStacks->count()],
        ['id' => 'roadmap', 'label' => 'Roadmap', 'count' => $roadmaps->count()],
        ['id' => 'schema', 'label' => 'Database', 'count' => $dbSchemas->count()],
        ['id' => 'costs', 'label' => 'Biaya', 'count' => null],
        ['id' => 'export', 'label' => 'Ekspor ke AI', 'count' => null],
    ];

    // UI prototype
    $isMobile = $project->ui_platform === 'mobile';
    $currentPlatform = $project->ui_platform === 'mobile' || (! $project->ui_platform && $recommendedPlatform === 'mobile') ? 'mobile' : 'web';
    $frameW = $isMobile ? 390 : 1280;
    $frameH = $isMobile ? 844 : 800;
    $frameGrid = $isMobile ? 'grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-4' : 'grid gap-4 sm:grid-cols-2 2xl:grid-cols-3';
    // Prototype mode: an iPhone-style device (thin bezel, 390x844 screen) or a browser window
    $devicePrototype = $isMobile
        ? 'rounded-[3.4rem] bg-[#141416] p-[11px] shadow-[inset_0_0_0_1.5px_rgba(255,255,255,0.12),0_40px_90px_-30px_rgba(0,0,0,0.9)]'
        : 'overflow-hidden rounded-xl shadow-[0_30px_80px_-30px_rgba(0,0,0,0.9)]';
    $screenPrototype = $isMobile ? 'rounded-[2.75rem]' : 'rounded-b-xl border border-t-0 border-white/10';
    $pendingCount = $screens->where('status', 'pending')->count();
    $uiCostLabel = $uiCost === 0 ? 'Gratis (pertama kali)' : $uiCost . ' token';
    $appHost = \Illuminate\Support\Str::slug($project->title) . '.app';
    $screenStatus = [
        'ready' => ['label' => 'Siap', 'variant' => 'emerald'],
        'pending' => ['label' => 'Menunggu', 'variant' => 'neutral'],
        'failed' => ['label' => 'Gagal', 'variant' => 'red'],
    ];

    // Change ideas above the chat input: written by the AI for this project, or general ones for older projects
    $suggestions = \App\Services\ProjectStudio::chatSuggestions($project);
    $suggestionsLabel = $suggestions === \App\Services\ProjectStudio::GENERAL_SUGGESTIONS ? 'Ide perubahan' : 'Ide perubahan untuk proyek ini';

    $rupiah = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');

    // The AI stores "No" / "Yes" for nullable columns; show it as a friendly status
    $columnStatus = function ($value) {
        $text = trim((string) $value);
        if (preg_match('/^(no|tidak|false|0|not\s*null|required|wajib)\b/i', $text)) {
            return 'Wajib';
        }
        if (preg_match('/^(yes|ya|true|1|null|nullable|optional|opsional)\b/i', $text)) {
            return 'Opsional';
        }

        return $text !== '' ? $text : '—';
    };

    // Markdown for the "Ekspor ke AI" tab, built from the real columns:
    // tech_stacks(layer,name,icon,description), milestones + roadmaps (WorkPlan::markdown),
    // db_schemas(table_name,table_desc) + db_columns(name,type,nullable,desc), project_costs(type,name,price)
    $flat = fn ($value) => trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
    $cell = fn ($value) => str_replace('|', '\|', $flat($value));

    $md = ['# AI Coding Context: ' . $flat($project->title), '', 'Generated by ideora. Use this file as the source of truth for this project.', ''];
    if (filled($project->description)) {
        array_push($md, '> ' . $flat($project->description), '');
    }

    array_push($md, '## 1. Product Requirements Document (PRD)', '', $hasPrd ? trim($project->prd_markdown) : '_No PRD yet._', '');

    array_push($md, '## 2. Recommended Tech Stack', '');
    if ($techStacks->isEmpty()) {
        $md[] = '_No tech stack yet._';
    }
    foreach ($techStacks as $tech) {
        $md[] = '- **' . $flat($tech->layer) . '**: ' . $flat($tech->name) . (filled($tech->icon) ? ' ' . $flat($tech->icon) : '');
        if (filled($tech->description)) {
            $md[] = '  ' . $flat($tech->description);
        }
    }
    $md[] = '';

    array_push($md, '## 3. Database Schema', '');
    if ($dbSchemas->isEmpty()) {
        array_push($md, '_No database schema yet._', '');
    }
    foreach ($dbSchemas as $schema) {
        $md[] = '### Table: `' . $flat($schema->table_name) . '`';
        if (filled($schema->table_desc)) {
            $md[] = $flat($schema->table_desc);
        }
        $md[] = '';
        if ($schema->columns->isEmpty()) {
            $md[] = '_No columns yet._';
        } else {
            array_push($md, '| Column | Type | Nullable | Description |', '| :--- | :--- | :--- | :--- |');
            foreach ($schema->columns as $column) {
                $md[] = '| `' . $cell($column->name) . '` | ' . $cell($column->type) . ' | ' . $cell($column->nullable) . ' | ' . $cell($column->desc) . ' |';
            }
        }
        $md[] = '';
    }

    // Milestones and tasks (older projects: "### Step N"), see WorkPlan::markdown()
    array_push($md, '## 4. Roadmap & Tasks', '', $roadmaps->isEmpty() ? '_No roadmap yet._' : \App\Services\WorkPlan::markdown($milestones, $roadmaps, 'en'), '');

    array_push($md, '## 5. Cost Estimate (IDR)', '', '- **First deployment cost**: ' . $rupiah($firstDeploymentCost), '', '### One-time');
    if ($oneTimeCosts->isEmpty()) {
        $md[] = '- None';
    }
    foreach ($oneTimeCosts as $item) {
        $md[] = '- ' . $flat($item->name) . ': ' . $rupiah($item->price);
    }
    array_push($md, '', '### Recurring (monthly)');
    if ($recurringCosts->isEmpty()) {
        $md[] = '- None';
    }
    foreach ($recurringCosts as $item) {
        $md[] = '- ' . $flat($item->name) . ': ' . ((float) $item->price > 0 ? $rupiah($item->price) . ' / month' : 'Free tier');
    }

    $aiContext = implode("\n", $md) . "\n";

    $inputClass = 'w-full rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20';
@endphp

{{-- Values that change between renders live in data-* attributes, never inside x-data: when the x-data text
     changes, Livewire's morph makes Alpine start a fresh state while a running job (screen generation)
     keeps updating the old one, so the page would show stale progress. --}}
<div
    data-tab="{{ $screens->isNotEmpty() ? 'ui' : 'prd' }}"
    data-selected="{{ $screens->first()?->id }}"
    data-platform="{{ $currentPlatform }}"
    data-style="{{ $lastChoice['style'] }}"
    data-color="{{ $lastChoice['color'] }}"
    data-title="{{ $project->title }}"
    data-desc="{{ $project->description }}"
    x-data="{
        pane: 'chat',
        tab: 'prd',
        tabs: @js(array_column($tabs, 'id')),

        draft: '',
        composerError: '',
        sending: false,
        pendingText: '',

        platformChoice: 'web',
        uiStarting: false,
        uiRunning: false,
        uiTotal: 0,
        uiDone: 0,
        generatingId: null,
        mode: 'prototype',
        selected: null,
        tick: 0,
        isFullscreen: false,
        deviceScale: 1,
        fitted: false,
        frameBg: {},
        frameIsReady: null,
        designOpen: false,
        styleChoice: 'auto',
        colorChoice: 'auto',
        colorHex: @js(config('ui_generation.colors')),
        uiQueue: [],
        uiApplying: false,

        // Progress bar above every tab
        jobVisible: false,
        jobDone: false,
        jobOk: false,
        jobPercent: 0,
        jobSeconds: 0,
        jobPhase: '',
        jobPhaseStart: 0,
        jobTimer: null,

        projectTitle: '',
        projectDesc: '',
        editInfoModalOpen: false,
        insufficientOpen: false,
        insufficientText: '',
        showErrorModal: false,
        errorMessage: '',
        deleteModalOpen: false,

        contextFilename: @js($contextFilename),
        toastOpen: false,
        toastMessage: '',
        toastTimer: null,

        init() {
            const initial = this.$root.dataset;
            this.tab = initial.tab;
            this.selected = initial.selected ? Number(initial.selected) : null;
            this.projectTitle = initial.title;
            this.projectDesc = initial.desc;
            this.scrollChat();
            if (this.$refs.chatList) {
                new MutationObserver(() => this.scrollChat()).observe(this.$refs.chatList, { childList: true });
            }
            const refit = () => this.$nextTick(() => this.fitDevice());
            this.$watch('mode', refit);
            this.$watch('tab', refit);
            this.$watch('pane', refit);
            this.$watch('isFullscreen', refit);
            this.$watch('selected', refit);
            this.$watch('busy', (busy) => busy ? this.startJob() : this.endJob());
            refit();
        },

        get busy() {
            return this.sending || this.uiStarting || this.uiRunning || this.uiApplying;
        },

        startJob() {
            clearInterval(this.jobTimer);
            Object.assign(this, { jobVisible: true, jobDone: false, jobOk: false, jobPercent: 2, jobSeconds: 0, jobPhase: '' });
            const started = Date.now();
            this.jobTimer = setInterval(() => {
                this.jobSeconds = Math.floor((Date.now() - started) / 1000);
                const phase = this.sending ? 'send' : (this.uiStarting ? 'plan' : (this.uiRunning ? 'screen' + this.uiDone : 'apply'));
                if (phase !== this.jobPhase) {
                    this.jobPhase = phase;
                    this.jobPhaseStart = Date.now();
                    if (phase === 'screen0') this.jobPercent = 2;
                }
                // The AI does not report how far it is: the bar slows down towards the end and only fills up when it is done
                const part = 0.95 * (1 - Math.exp(-(Date.now() - this.jobPhaseStart) / 35000));
                const percent = this.uiRunning ? (this.uiDone + part) / Math.max(1, this.uiTotal) * 100 : (this.uiApplying ? 97 : part * 100);
                this.jobPercent = Math.min(98, Math.max(this.jobPercent, percent));
            }, 250);
        },

        endJob() {
            clearInterval(this.jobTimer);
            if (! this.jobOk) {
                this.jobVisible = false;
                return;
            }
            this.jobPercent = 100;
            this.jobDone = true;
            this.jobTimer = setTimeout(() => { this.jobVisible = false; }, 1500);
        },

        get jobText() {
            if (this.jobDone) return 'Selesai diperbarui';
            if (this.sending) return 'Lagi memperbarui proyekmu…';
            if (this.uiStarting) return 'Lagi menyusun daftar layar…';
            if (this.uiRunning) return this.uiCurrent.verb + ' layar ' + this.uiCurrent.number + ' dari ' + this.uiCurrent.total + (this.uiCurrent.name ? ': ' + this.uiCurrent.name : '') + '…';
            return 'Menerapkan tampilan baru…';
        },

        get jobHint() {
            if (this.jobDone) return '';
            if (this.sending) return 'Biasanya 30–90 detik. Biarkan halaman ini tetap terbuka.';
            if (this.uiRunning) return 'Sekitar 1 menit per layar. Biarkan halaman ini tetap terbuka.';
            return 'Biarkan halaman ini tetap terbuka.';
        },

        openTab(id) {
            this.tab = id;
            this.pane = 'result';
        },

        // 'Ubah lewat chat' above the PRD: on phones the chat is a separate pane
        focusComposer() {
            this.pane = 'chat';
            this.$nextTick(() => this.$refs.composer && this.$refs.composer.focus());
        },

        // Primary color shown in the style previews of the design picker
        get accentStyle() {
            return 'background-color:' + (this.colorChoice === 'auto' ? '#8b5cf6' : this.colorHex[this.colorChoice]);
        },

        scrollChat() {
            this.$nextTick(() => {
                const list = this.$refs.chatScroll;
                if (list) list.scrollTop = list.scrollHeight;
            });
        },

        useSuggestion(text) {
            this.draft = text;
            this.$nextTick(() => this.$refs.composer.focus());
        },

        failed(result, fallback) {
            if (result && result.insufficient) {
                this.insufficientText = result.error;
                this.insufficientOpen = true;
                return;
            }
            this.errorMessage = result && result.error ? result.error : fallback;
            this.showErrorModal = true;
        },

        sendMessage() {
            const text = this.draft.trim();
            if (this.busy || text.length < 3) return;
            this.composerError = '';
            this.sending = true;
            this.pendingText = text;
            this.draft = '';
            this.scrollChat();
            const before = this.frameAddress();

            this.$wire.sendMessage(text).then((result) => {
                this.sending = false;
                this.pendingText = '';
                if (result && result.success) {
                    this.jobOk = true;
                    this.projectTitle = result.title;
                    this.projectDesc = result.description;
                    this.syncTitle(result.title);
                    if (result.ui_changed) {
                        // Show the prototype: colours and fonts are done, changed screens are edited one by one
                        this.tab = 'ui';
                        if (this.mode === 'code') this.mode = 'prototype';
                        if (window.innerWidth < 1024) this.pane = 'result';
                        const ids = result.screen_ids;
                        const known = Array.from(this.$root.querySelectorAll('[data-frame]')).map((el) => Number(el.dataset.screenId));
                        if (ids.length ? ! ids.includes(this.selected) : ! known.includes(this.selected)) this.selected = ids.length ? ids[0] : known[0];
                        this.queueScreens(ids);
                        if (! ids.length) {
                            this.showApplying(before);
                            return;
                        }
                    }
                    this.notify('Proyek sudah diperbarui.');
                } else if (result && result.replied) {
                    // The AI reply in the chat explains the failure and the refund
                } else if (result && result.insufficient) {
                    this.draft = text;
                    this.failed(result);
                } else {
                    this.draft = text;
                    this.composerError = result && result.error ? result.error : 'Pesan belum terkirim. Coba lagi ya.';
                }
                this.scrollChat();
            }, () => {
                this.sending = false;
                this.pendingText = '';
                this.draft = text;
                this.composerError = 'Koneksi ke server terputus. Pesanmu belum terkirim, coba kirim lagi ya.';
            });
        },

        frameAddress() {
            const frame = this.$root.querySelector('[data-screen-id=\'' + this.selected + '\'] iframe');
            return frame ? frame.getAttribute('src') : '';
        },

        // Colours and fonts change at once: keep the loading cover up until the new screen has its styles
        async showApplying(before) {
            this.uiApplying = true;
            const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
            const ready = this.frameAddress() === before ? null : new Promise((resolve) => { this.frameIsReady = resolve; });
            await Promise.all([pause(1000), Promise.race([ready, pause(8000)])]);
            this.uiApplying = false;
            this.notify('Tampilan sudah diperbarui.');
            this.scrollChat();
        },

        // Atur tampilan dialog: device, style and color are picked before anything is generated
        openDesign() {
            if (this.busy) return;
            // Read at click time: the attributes follow the latest render (last picks, current platform)
            const last = this.$root.dataset;
            this.platformChoice = last.platform;
            this.styleChoice = last.style;
            this.colorChoice = last.color;
            this.designOpen = true;
        },

        startUi() {
            if (this.busy) return;
            this.designOpen = false;
            this.uiStarting = true;
            this.tab = 'ui';
            if (window.innerWidth < 1024) this.pane = 'result';
            this.scrollChat();

            this.$wire.startUi(this.platformChoice, this.styleChoice, this.colorChoice).then((result) => {
                this.uiStarting = false;
                if (result && result.success) {
                    this.selected = result.screen_ids.length ? result.screen_ids[0] : null;
                    this.mode = 'prototype';
                    this.queueScreens(result.screen_ids);
                } else {
                    this.failed(result, 'Daftar layar belum berhasil disusun. Coba lagi ya.');
                }
            }, () => {
                this.uiStarting = false;
                this.failed(null, 'Koneksi ke server terputus. Coba lagi sebentar lagi ya.');
            });
        },

        // Screens are built one at a time; retries of failed screens join the same queue
        queueScreens(ids) {
            const added = ids.filter((id) => id !== this.generatingId && ! this.uiQueue.includes(id));
            if (! added.length) return;
            this.uiQueue.push(...added);
            if (this.uiRunning) {
                this.uiTotal += added.length;
                return;
            }
            this.processQueue();
        },

        async processQueue() {
            this.uiRunning = true;
            this.uiTotal = this.uiQueue.length;
            this.uiDone = 0;
            const again = new Set();
            let blocked = null;
            while (this.uiQueue.length && ! blocked) {
                const id = this.uiQueue.shift();
                this.generatingId = id;
                let result = null;
                try {
                    // Never wait forever on one screen (the server stops after 420 seconds)
                    result = await Promise.race([
                        this.$wire.generateScreen(id),
                        new Promise((resolve, reject) => setTimeout(() => reject(new Error('timeout')), 480000)),
                    ]);
                } catch (error) {
                    // The screen stays pending/failed and can be retried
                }
                this.uiDone++;
                if (result && result.blocked) {
                    blocked = result;
                } else if (! (result && result.success) && ! again.has(id)) {
                    // A failed screen gets one more turn after the others
                    again.add(id);
                    this.uiQueue.push(id);
                    this.uiTotal++;
                }
            }
            this.uiQueue = [];
            this.generatingId = null;
            this.jobOk = ! blocked && ! this.$root.querySelector('[data-frame][data-screen-status=failed]');
            this.uiRunning = false;
            if (blocked) this.failed(blocked);
            this.scrollChat();
        },

        isQueued(id) {
            return this.uiQueue.includes(id);
        },

        // The screen being built, numbered like the screen pills (re-read whenever generatingId changes)
        get uiCurrent() {
            const frames = Array.from(this.$root.querySelectorAll('[data-frame]'));
            const index = frames.findIndex((el) => Number(el.dataset.screenId) === this.generatingId);
            const done = frames.filter((el) => el.dataset.screenStatus !== 'pending').length;
            if (index < 0) {
                return { verb: 'Membuat', number: Math.min(this.uiDone + 1, this.uiTotal), total: this.uiTotal, name: '', percent: 0 };
            }
            // A change from the chat edits some of the screens: count those, not all of them
            if (frames[index].dataset.screenBuilt === '1') {
                return { verb: 'Memperbarui', number: Math.min(this.uiDone + 1, this.uiTotal), total: this.uiTotal, name: frames[index].dataset.screenName, percent: Math.round(this.uiDone / this.uiTotal * 100) };
            }
            return { verb: 'Membuat', number: index + 1, total: frames.length, name: frames[index].dataset.screenName, percent: Math.round(done / frames.length * 100) };
        },

        resumeScreens() {
            const ids = Array.from(this.$root.querySelectorAll('[data-frame][data-screen-status=pending]')).map((el) => Number(el.dataset.screenId));
            this.queueScreens(ids);
        },

        onFrameMessage(event) {
            const data = event.data;
            if (! data || typeof data.type !== 'string') return;
            const frames = Array.from(this.$root.querySelectorAll('iframe[data-screen-frame]'));
            const source = frames.find((frame) => frame.contentWindow === event.source);
            if (! source) return;

            // The screen tells its background colour so the phone status bar matches it
            if (data.type === 'ideora-bg') {
                const id = Number(source.closest('[data-frame]').dataset.screenId);
                if (typeof data.color === 'string' && /^(rgba?|oklch|oklab|lab|lch|color)\([\w\s.,%/-]+\)$/.test(data.color) && ! /^rgba\(0, 0, 0, 0\)$/.test(data.color)) {
                    this.frameBg = Object.assign({}, this.frameBg, { [id]: data.color });
                }
                return;
            }
            // The selected screen has its styles
            if (data.type === 'ideora-ready') {
                if (this.frameIsReady && Number(source.closest('[data-frame]').dataset.screenId) === this.selected) this.frameIsReady();
                return;
            }
            if (data.type !== 'ideora-nav' || typeof data.slug !== 'string') return;
            const target = Array.from(this.$root.querySelectorAll('[data-frame]')).find((el) => el.dataset.screenSlug === data.slug);
            if (! target) {
                this.notify('Layar itu belum ada di prototype ini.');
                return;
            }
            this.selected = Number(target.dataset.screenId);
            this.mode = 'prototype';
        },

        // Phones (390x844 screen) and browser windows (1280x800) are drawn at real size and scaled to fit
        deviceSize(mobile) {
            return mobile ? { w: 412, h: 866 } : { w: 1280, h: 844 };
        },

        fitDevice() {
            const stage = this.$refs.stage;
            const scroller = this.$refs.resultScroll;
            if (! stage || ! scroller || ! stage.clientWidth) return;
            const size = this.deviceSize(stage.dataset.mobile === '1');
            const top = stage.getBoundingClientRect().top - scroller.getBoundingClientRect().top + scroller.scrollTop;
            // Below the stage: its padding + border (34px) and the panel's bottom padding (24px)
            const height = this.isFullscreen ? window.innerHeight - 48 : scroller.clientHeight - top - 60;
            const width = this.isFullscreen ? window.innerWidth - 48 : stage.clientWidth - 34;
            // The 0.3 floor only applies to the height limit: the width limit always wins, so the frame never gets wider than the stage on phones
            const scale = Math.min(1, Math.max(0.3, height / size.h), width / size.w);
            this.deviceScale = Math.max(0.1, Math.floor(scale * 1000) / 1000);
            // The stage stays invisible until this first fit, so the unscaled frame never jumps on load
            this.fitted = true;
        },

        deviceBox(mobile) {
            if (this.mode !== 'prototype') return '';
            const size = this.deviceSize(mobile);
            return 'width:' + Math.round(size.w * this.deviceScale) + 'px;height:' + Math.round(size.h * this.deviceScale) + 'px';
        },

        deviceStyle(mobile) {
            if (this.mode !== 'prototype') return '';
            const size = this.deviceSize(mobile);
            return 'width:' + size.w + 'px;height:' + size.h + 'px;transform:scale(' + this.deviceScale + ');transform-origin:0 0';
        },

        viewportStyle(vw, w, h, mobile) {
            if (this.mode === 'overview') return 'height:' + Math.round((vw || 280) * h / w) + 'px';
            return mobile ? 'height:844px' : 'height:800px';
        },

        innerStyle(vw, w, h) {
            if (this.mode !== 'overview') return 'position:absolute;inset:0';
            return 'width:' + w + 'px;height:' + h + 'px;transform:scale(' + ((vw || 280) / w) + ');transform-origin:0 0;pointer-events:none';
        },

        // Resolves only when the code is on the clipboard
        copyCode(id) {
            const source = document.getElementById('screen-code-' + id);
            if (! source) return Promise.reject(new Error('missing code'));
            return this.copyText(source.textContent).then(() => {
                this.notify('Kode berhasil disalin. Tinggal tempel di proyekmu.');
            }, (error) => {
                this.failed(null, 'Gagal menyalin otomatis. Blok kodenya lalu salin manual ya.');
                throw error;
            });
        },

        fullscreen() {
            const stage = this.$refs.stage;
            if (stage && stage.requestFullscreen) stage.requestFullscreen();
        },

        saveInfo() {
            let self = this;
            let previous = { title: this.projectTitle, desc: this.projectDesc };
            this.editInfoModalOpen = false;
            self.projectTitle = self.$wire.editTitleInput;
            self.projectDesc = self.$wire.editDescInput;
            self.syncTitle(self.projectTitle);
            // Livewire rejects the call on a validation error (422) or a failed request: undo the optimistic update.
            this.$wire.saveInfo().catch((error) => {
                self.projectTitle = previous.title;
                self.projectDesc = previous.desc;
                self.syncTitle(previous.title);
                if (! error || error.status !== 422) {
                    self.failed(null, 'Judul dan deskripsi belum tersimpan. Cek koneksimu, lalu coba simpan lagi ya.');
                }
            });
        },

        moveTab(step) {
            let index = this.tabs.indexOf(this.tab);
            if (step === 'first') {
                index = 0;
            } else if (step === 'last') {
                index = this.tabs.length - 1;
            } else {
                index = (index + step + this.tabs.length) % this.tabs.length;
            }
            this.tab = this.tabs[index];
            this.$nextTick(() => {
                const button = this.$refs['tab-' + this.tab];
                if (button) button.focus();
            });
        },

        closeTopModal() {
            if (this.showErrorModal) {
                this.showErrorModal = false;
            } else if (this.insufficientOpen) {
                this.insufficientOpen = false;
            } else if (this.deleteModalOpen) {
                this.deleteModalOpen = false;
            } else if (this.designOpen) {
                this.designOpen = false;
            } else if (this.editInfoModalOpen) {
                this.editInfoModalOpen = false;
            }
        },

        syncTitle(title) {
            document.title = title + ' - ideora';
            window.dispatchEvent(new CustomEvent('project-title-updated', { detail: { title: title } }));
        },

        notify(message) {
            this.toastMessage = message;
            this.toastOpen = true;
            clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => { this.toastOpen = false; }, 3000);
        },

        copyText(text, host) {
            if (navigator.clipboard && window.isSecureContext) {
                return navigator.clipboard.writeText(text);
            }
            return new Promise((resolve, reject) => {
                const previousFocus = document.activeElement;
                const area = document.createElement('textarea');
                area.value = text;
                area.setAttribute('readonly', '');
                area.style.position = 'fixed';
                area.style.top = '0';
                area.style.opacity = '0';
                (host || document.body).appendChild(area);
                area.focus();
                area.select();
                let copied = false;
                try { copied = document.execCommand('copy'); } catch (error) { copied = false; }
                area.remove();
                if (previousFocus && previousFocus.focus) previousFocus.focus();
                copied ? resolve() : reject(new Error('copy failed'));
            });
        },

        downloadText(filename, text) {
            const url = URL.createObjectURL(new Blob([text], { type: 'text/markdown;charset=utf-8' }));
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },
    }"
    x-on:keydown.escape.window="closeTopModal()"
    x-on:message.window="onFrameMessage($event)"
    x-on:fullscreenchange.document="isFullscreen = !! document.fullscreenElement"
    x-on:resize.window.debounce.100ms="fitDevice()"
    x-on:info-saved="notify('Judul dan deskripsi tersimpan.')"
    class="lp-body flex min-h-0 flex-1 flex-col"
>
    {{-- ============================== STUDIO BAR ============================== --}}
    {{-- The only header of this page (the layout runs in focus mode: no top bar, sidebar as a slide-over) --}}
    <div class="flex h-14 shrink-0 items-center gap-2 border-b border-white/[0.06] px-3 sm:gap-3 sm:px-4">
        <button type="button" x-on:click="sidebarOpen = ! sidebarOpen" aria-controls="dashboard-sidebar" :aria-expanded="sidebarOpen" aria-label="Buka menu" title="Menu" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-white/[0.05] hover:text-white sm:h-9 sm:w-9">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/></svg>
        </button>
        <a href="/dashboard" wire:navigate class="hidden shrink-0 rounded-md text-sm text-zinc-400 transition hover:text-zinc-200 sm:inline">Proyek</a>
        <x-dash.icon name="chevron-right" class="hidden h-3.5 w-3.5 shrink-0 text-zinc-600 sm:block" />
        <div class="flex min-w-0 flex-1 items-baseline gap-2">
            <h1 class="truncate text-sm font-medium text-white" x-text="projectTitle" :title="projectDesc">{{ $project->title }}</h1>
            @if ($updatedLabel)
                <span class="hidden shrink-0 text-[11px] text-zinc-400 xl:inline">Diperbarui {{ $updatedLabel }}</span>
            @endif
        </div>

        {{-- Small screens show one side at a time --}}
        <div role="group" aria-label="Tampilkan bagian" class="flex shrink-0 rounded-lg border border-white/10 bg-white/[0.03] p-0.5 lg:hidden">
            <button type="button" x-on:click="pane = 'chat'" :aria-pressed="pane === 'chat'" class="inline-flex h-10 items-center gap-1.5 rounded-md px-2.5 text-xs font-medium transition sm:h-8" :class="pane === 'chat' ? 'bg-violet-500/20 text-white' : 'text-zinc-400 hover:text-white'">
                <x-dash.icon name="message" class="h-3.5 w-3.5 max-sm:hidden" />
                Chat
            </button>
            <button type="button" x-on:click="pane = 'result'" :aria-pressed="pane === 'result'" class="inline-flex h-10 items-center gap-1.5 rounded-md px-2.5 text-xs font-medium transition sm:h-8" :class="pane === 'result' ? 'bg-violet-500/20 text-white' : 'text-zinc-400 hover:text-white'">
                <x-dash.icon name="eye" class="h-3.5 w-3.5 max-sm:hidden" />
                Hasil
            </button>
        </div>

        <a href="/dashboard/pricing" wire:navigate title="Saldo token workspace" class="hidden h-9 shrink-0 items-center gap-1.5 rounded-lg border border-white/10 bg-white/[0.03] px-2.5 text-xs font-medium tabular-nums text-zinc-200 transition hover:border-white/20 hover:bg-white/[0.06] sm:inline-flex">
            <img src="{{ asset('assets/icon-images/emerald-icon.png') }}" alt="" class="h-4 w-4 object-contain">
            {{ number_format($tokenBalance, 0, ',', '.') }}<span class="sr-only"> token</span>
        </a>

        <x-theme-toggle class="max-sm:hidden sm:h-9 sm:w-9" />

        <div class="relative shrink-0" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
            <button type="button" x-on:click="open = ! open" :aria-expanded="open" aria-controls="project-more-actions" aria-label="Aksi lainnya" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-white/10 bg-white/[0.03] text-zinc-300 transition hover:border-white/20 hover:bg-white/[0.06] hover:text-white sm:h-9 sm:w-9">
                <x-dash.icon name="more" class="h-4 w-4" />
            </button>
            <div id="project-more-actions" x-show="open" x-transition.origin.top.right style="display: none;" class="absolute right-0 top-full z-30 mt-2 w-56 rounded-xl border border-white/10 bg-[#100f1b] p-1 shadow-2xl">
                <button type="button" x-on:click="open = false; editInfoModalOpen = true; $wire.editTitleInput = projectTitle; $wire.editDescInput = projectDesc;" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-zinc-300 transition hover:bg-white/[0.05] hover:text-white">
                    <x-dash.icon name="pencil" class="h-4 w-4 text-zinc-500" />
                    Ubah judul &amp; deskripsi
                </button>
                <div class="my-1 h-px bg-white/5" aria-hidden="true"></div>
                <button type="button" x-on:click="open = false; deleteModalOpen = true" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-red-300 transition hover:bg-red-500/10 hover:text-red-200">
                    <x-dash.icon name="trash" class="h-4 w-4" />
                    Hapus proyek
                </button>
            </div>
        </div>
    </div>

    @if ($errors->has('editTitleInput') || $errors->has('editDescInput'))
        <p role="alert" class="flex shrink-0 items-start gap-2 border-b border-red-500/20 bg-red-500/10 px-4 py-2 text-xs leading-relaxed text-red-300 sm:px-5">
            <x-dash.icon name="alert" class="mt-0.5 h-3.5 w-3.5 shrink-0" />
            Judul atau deskripsi belum tersimpan. Keduanya wajib diisi, judul maksimal 255 karakter dan deskripsi maksimal 1.000 karakter.
        </p>
    @endif

    <div class="flex min-h-0 flex-1">
        {{-- ============================== CHAT ============================== --}}
        <section aria-label="Chat dengan AI" class="flex min-h-0 flex-1 flex-col border-white/[0.06] lg:flex lg:w-[380px] lg:flex-none lg:border-r xl:w-[420px]" :class="{ 'flex': pane === 'chat', 'hidden': pane !== 'chat' }">
            <div x-ref="chatScroll" class="custom-scrollbar min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-5">
                <div x-ref="chatList" class="flex flex-col gap-4" aria-live="polite">
                    @foreach ($messages as $message)
                        @php
                            $type = $message->type();
                            $openOffer = $type === 'ui_offer' && empty($message->meta['answered']);
                        @endphp

                        @if ($message->role === 'user')
                            <div wire:key="msg-{{ $message->id }}" class="flex justify-end pl-8">
                                <p class="whitespace-pre-line break-words rounded-2xl rounded-br-md bg-violet-600 px-3.5 py-2.5 text-sm leading-relaxed text-white">{{ $message->content }}</p>
                            </div>
                        @else
                            <div wire:key="msg-{{ $message->id }}" class="flex gap-2.5 pr-4">
                                <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-violet-500/15 text-violet-300 ring-1 ring-violet-500/30" aria-hidden="true">
                                    <x-dash.icon name="sparkles" class="h-3.5 w-3.5" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p @class([
                                        'whitespace-pre-line break-words rounded-2xl rounded-tl-md border px-3.5 py-2.5 text-sm leading-relaxed',
                                        'border-red-500/20 bg-red-500/[0.06] text-red-200' => $type === 'error',
                                        'border-white/10 bg-white/[0.03] text-zinc-200' => $type !== 'error',
                                    ])>{{ $message->content }}</p>

                                    @if ($openOffer)
                                        <div class="mt-2.5 flex flex-col gap-2">
                                            <button type="button" x-on:click="openDesign()" :disabled="busy" class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-violet-600 px-4 text-sm font-semibold text-white shadow-[0_8px_24px_-10px_rgba(139,92,246,0.8)] transition hover:bg-violet-500 disabled:opacity-50">
                                                <x-dash.icon name="sparkles" class="h-4 w-4" />
                                                Pilih gaya &amp; buat tampilan
                                            </button>
                                            <div class="flex items-center justify-between gap-2 px-1 text-[11px]">
                                                <span class="text-zinc-400">Biaya: <strong class="font-medium text-emerald-300">{{ $uiCostLabel }}</strong></span>
                                                <button type="button" wire:click="dismissUiOffer" :disabled="busy" class="rounded px-1 text-zinc-400 underline-offset-2 transition hover:text-zinc-200 hover:underline disabled:opacity-50">Nanti saja</button>
                                            </div>
                                        </div>
                                    @elseif (in_array($type, ['summary', 'change'], true))
                                        <button type="button" x-on:click="openTab('prd')" class="relative mt-1.5 inline-flex items-center gap-1 rounded px-1 text-xs font-medium text-violet-300 transition after:absolute after:-inset-x-1 after:-top-1.5 after:-bottom-4 hover:text-violet-200 lg:hidden">
                                            Lihat hasil
                                            <x-dash.icon name="arrow-right" class="h-3 w-3" />
                                        </button>
                                    @elseif (in_array($type, ['ui_plan', 'ui_done'], true))
                                        <button type="button" x-on:click="openTab('ui')" class="relative mt-1.5 inline-flex items-center gap-1 rounded px-1 text-xs font-medium text-violet-300 transition after:absolute after:-inset-x-1 after:-top-1.5 after:-bottom-4 hover:text-violet-200">
                                            Buka tab Tampilan
                                            <x-dash.icon name="arrow-right" class="h-3 w-3" />
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endif
                    @endforeach

                    {{-- Message being sent (shown right away, replaced by the saved one) --}}
                    <div x-show="sending" style="display: none;" class="flex justify-end pl-8">
                        <p class="whitespace-pre-line break-words rounded-2xl rounded-br-md bg-violet-600 px-3.5 py-2.5 text-sm leading-relaxed text-white" x-text="pendingText"></p>
                    </div>

                    {{-- AI is working --}}
                    <div x-show="sending || uiStarting || uiRunning" style="display: none;" class="flex gap-2.5 pr-4">
                        <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-violet-500/15 text-violet-300 ring-1 ring-violet-500/30" aria-hidden="true">
                            <x-dash.icon name="sparkles" class="h-3.5 w-3.5" />
                        </span>
                        <div class="flex min-w-0 items-center gap-2.5 rounded-2xl rounded-tl-md border border-white/10 bg-white/[0.03] px-3.5 py-2.5 text-sm text-zinc-400">
                            <span class="flex shrink-0 gap-1" aria-hidden="true">
                                <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-violet-400 [animation-delay:-0.3s]"></span>
                                <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-violet-400 [animation-delay:-0.15s]"></span>
                                <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-violet-400"></span>
                            </span>
                            <div class="min-w-0">
                                <span role="status" x-text="sending ? 'Lagi memperbarui proyekmu… biasanya 30–90 detik.' : (uiStarting ? 'Lagi menyusun daftar layar…' : 'Lagi ' + uiCurrent.verb.toLowerCase() + ' layar ' + uiCurrent.number + ' dari ' + uiCurrent.total + '…')"></span>
                                <div class="mt-2 h-1 overflow-hidden rounded-full bg-white/[0.08] lg:hidden" aria-hidden="true">
                                    <div class="h-full rounded-full bg-violet-500 transition-[width] duration-500" :style="'width:' + jobPercent + '%'"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Composer --}}
            <div class="shrink-0 border-t border-white/[0.06] p-3 sm:p-4">
                {{-- A click puts the idea in the input (not sent yet), so it can be edited first --}}
                <div x-show="! draft && ! busy" class="mb-3">
                    <p id="chat-suggestions-label" class="mb-1.5 flex items-center gap-1.5 px-1 text-[11px] font-medium text-zinc-400">
                        <x-dash.icon name="lightbulb" class="h-3.5 w-3.5 text-amber-300/80" />
                        {{ $suggestionsLabel }}
                    </p>
                    <ul aria-labelledby="chat-suggestions-label" class="divide-y divide-white/[0.06] overflow-hidden rounded-xl border border-white/[0.08] bg-white/[0.02]">
                        @foreach ($suggestions as $suggestion)
                            <li wire:key="suggestion-{{ $loop->index }}-{{ md5($suggestion) }}">
                                <button type="button" x-on:click="useSuggestion(@js($suggestion))" class="group flex min-h-10 w-full items-center gap-3 px-3 py-2 text-left text-[13px] leading-snug text-zinc-200 transition hover:bg-violet-500/[0.08] hover:text-white focus-visible:bg-violet-500/[0.08] focus-visible:outline-none sm:min-h-9">
                                    <span class="min-w-0 flex-1">{{ $suggestion }}</span>
                                    <x-dash.icon name="arrow-right" class="h-3.5 w-3.5 shrink-0 text-zinc-500 transition group-hover:translate-x-0.5 group-hover:text-violet-300 group-focus-visible:text-violet-300" />
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <form x-on:submit.prevent="sendMessage()" class="rounded-2xl border border-white/10 bg-white/[0.03] transition focus-within:border-violet-500/50 focus-within:ring-2 focus-within:ring-violet-500/15">
                    <label for="studio-chat-input" class="sr-only">Pesan untuk AI</label>
                    <textarea
                        id="studio-chat-input"
                        x-ref="composer"
                        x-model="draft"
                        x-on:input="composerError = ''"
                        x-on:keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); sendMessage(); }"
                        :disabled="busy"
                        rows="2"
                        maxlength="1000"
                        placeholder="Ketik perubahan yang kamu mau…"
                        class="custom-scrollbar block max-h-40 min-h-[3.25rem] w-full resize-none bg-transparent px-3.5 pt-3 text-sm leading-relaxed text-white [field-sizing:content] placeholder:text-zinc-600 focus:outline-none disabled:opacity-60"
                    ></textarea>
                    <div class="flex items-center justify-between gap-2 px-3 pb-2.5 pt-1">
                        <span class="flex min-w-0 items-center gap-1.5 truncate text-[11px] text-zinc-400">
                            <img src="{{ asset('assets/icon-images/emerald-icon.png') }}" alt="" class="h-3.5 w-3.5 shrink-0 object-contain">
                            {{ $editCost }} token per perubahan
                        </span>
                        <button type="submit" :disabled="busy || draft.trim().length < 3" aria-label="Kirim pesan" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-violet-600 text-white transition hover:bg-violet-500 disabled:opacity-40 sm:h-8 sm:w-8">
                            <x-dash.icon name="send" class="h-4 w-4" />
                        </button>
                    </div>
                </form>

                <p x-show="composerError" style="display: none;" role="alert" class="mt-2 text-xs leading-relaxed text-red-400" x-text="composerError"></p>
                <p x-show="uiRunning || uiStarting" style="display: none;" class="mt-2 text-[11px] leading-relaxed text-zinc-400">Tunggu tampilan selesai dibuat dulu ya, baru kirim perubahan.</p>
                <p x-show="! composerError && ! uiRunning && ! uiStarting" class="mt-2 hidden text-[11px] text-zinc-400 sm:block">Enter untuk kirim · Shift + Enter untuk baris baru</p>
            </div>
        </section>

        {{-- ============================== RESULT ============================== --}}
        <section aria-label="Hasil proyek" class="hidden min-h-0 min-w-0 flex-1 flex-col lg:flex" :class="{ 'flex': pane === 'result', 'hidden': pane !== 'result' }">
            <div class="shrink-0 border-b border-white/[0.06] px-3 py-2.5 sm:px-5">
                <div class="-m-1 overflow-x-auto p-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    <div
                        role="tablist"
                        aria-label="Hasil proyek"
                        class="inline-flex gap-1 lg:flex-wrap"
                        x-on:keydown.arrow-right.prevent="moveTab(1)"
                        x-on:keydown.arrow-left.prevent="moveTab(-1)"
                        x-on:keydown.home.prevent="moveTab('first')"
                        x-on:keydown.end.prevent="moveTab('last')"
                    >
                        @foreach ($tabs as $item)
                            <button
                                type="button"
                                role="tab"
                                id="tab-{{ $item['id'] }}"
                                x-ref="tab-{{ $item['id'] }}"
                                aria-controls="panel-{{ $item['id'] }}"
                                :aria-selected="tab === @js($item['id'])"
                                :tabindex="tab === @js($item['id']) ? 0 : -1"
                                x-on:click="tab = @js($item['id'])"
                                class="inline-flex h-8 shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-3 text-sm font-medium transition"
                                :class="tab === @js($item['id']) ? 'bg-violet-500/15 text-white ring-1 ring-inset ring-violet-500/30' : 'text-zinc-400 hover:bg-white/[0.04] hover:text-white'"
                            >
                                {{ $item['label'] }}
                                @if (! is_null($item['count']))
                                    <span class="rounded-md px-1.5 py-0.5 text-[10px] font-medium tabular-nums" :class="tab === @js($item['id']) ? 'bg-violet-500/20 text-violet-200' : 'bg-white/[0.06] text-zinc-400'">{{ $item['count'] }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Progress of whatever the AI is changing: above the content, so it is visible in every tab --}}
            <div x-show="jobVisible" x-transition.opacity style="display: none;" class="shrink-0 border-b border-violet-500/20 bg-violet-500/[0.06] px-4 py-3 sm:px-6">
                <div class="flex items-center gap-3">
                    <svg x-show="! jobDone" class="h-5 w-5 shrink-0 animate-spin text-violet-300" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-20" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path></svg>
                    <span x-show="jobDone" style="display: none;" class="text-emerald-300"><x-dash.icon name="check" class="h-5 w-5" /></span>
                    <div class="min-w-0 flex-1">
                        <p role="status" class="truncate text-sm font-medium text-white" x-text="jobText"></p>
                        <p x-show="jobHint" class="text-xs leading-relaxed text-zinc-400" x-text="jobHint"></p>
                    </div>
                    <span class="shrink-0 text-xs tabular-nums text-zinc-400" x-text="jobSeconds + ' detik'"></span>
                </div>
                <div role="progressbar" aria-label="Proses perubahan" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="Math.round(jobPercent)" class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-white/[0.08]">
                    <div class="h-full rounded-full transition-[width] duration-500" :class="jobDone ? 'bg-emerald-500' : 'bg-violet-500'" :style="'width:' + jobPercent + '%'"></div>
                </div>
            </div>

            <div x-ref="resultScroll" class="custom-scrollbar min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-6 sm:py-6">
                {{-- TAB: PRD --}}
                <section id="panel-prd" role="tabpanel" aria-labelledby="tab-prd" tabindex="0" x-show="tab === 'prd'" @if ($screens->isNotEmpty()) style="display: none;" @endif class="mx-auto max-w-4xl rounded-2xl">
                    <h2 class="sr-only">PRD</h2>
                    @if ($hasPrd)
                        <div x-ref="prdSource" class="hidden" aria-hidden="true">{{ $project->prd_markdown }}</div>
                        {{-- What to do after reading the PRD: one question, two answers (change it, or take it to a coding agent) --}}
                        <div class="@container mb-6 rounded-2xl border border-violet-500/20 bg-violet-500/[0.06] p-4 sm:p-5">
                            <div class="flex flex-col gap-4 @xl:flex-row @xl:items-center">
                                <div class="flex min-w-0 flex-1 items-start gap-3">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-violet-500/15 text-violet-300" aria-hidden="true">
                                        <x-dash.icon name="file" class="h-4 w-4" />
                                    </span>
                                    <div class="min-w-0">
                                        <h3 class="text-sm font-medium text-white">Sudah sesuai dengan idemu?</h3>
                                        <p class="mt-0.5 text-xs leading-relaxed text-zinc-400">Baca PRD di bawah. Ada yang kurang? Ubah lewat chat. Sudah pas? Kirim ke coding agent.</p>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-2 @xl:flex @xl:shrink-0">
                                    <x-dash.button size="sm" icon="message" x-on:click="focusComposer()">Ubah lewat chat</x-dash.button>
                                    <x-dash.button size="sm" variant="primary" icon-right="arrow-right" x-on:click="openTab('export')">Sudah, ekspor</x-dash.button>
                                </div>
                            </div>
                        </div>

                        <div class="mb-4 flex flex-wrap items-center justify-between gap-3" x-data="{ copied: false }">
                            <p class="text-sm font-medium text-white">Dokumen PRD</p>
                            <div class="flex gap-2">
                                <x-dash.button size="sm" icon="copy" x-on:click="copyText($refs.prdSource.textContent).then(() => { copied = true; setTimeout(() => copied = false, 2000); }, () => failed(null, 'Gagal menyalin otomatis. Coba unduh file-nya saja ya.'))">
                                    <span x-text="copied ? 'Tersalin' : 'Salin'">Salin</span>
                                </x-dash.button>
                                <x-dash.button size="sm" icon="download" x-on:click="downloadText('README.md', $refs.prdSource.textContent)">Unduh .md</x-dash.button>
                            </div>
                        </div>
                        <article class="lp-prose rounded-2xl border border-white/10 bg-white/[0.02] p-5 sm:p-8">{!! $prdHtml !!}</article>
                    @else
                        <x-dash.empty-state icon="file" title="PRD belum ada" description="Minta lewat chat, misalnya “Buatkan PRD lengkap untuk proyek ini”." />
                    @endif
                </section>

                {{-- TAB: UI PROTOTYPE --}}
                <section id="panel-ui" role="tabpanel" aria-labelledby="tab-ui" tabindex="0" x-show="tab === 'ui'" @if ($screens->isEmpty()) style="display: none;" @endif class="rounded-2xl">
                    <h2 class="sr-only">Tampilan</h2>

                    {{-- Planning the screens --}}
                    <div x-show="uiStarting" style="display: none;" class="mx-auto mb-5 flex max-w-2xl items-center gap-3 rounded-2xl border border-violet-500/20 bg-violet-500/[0.06] px-5 py-4">
                        <svg class="h-5 w-5 shrink-0 animate-spin text-violet-300" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-20" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path></svg>
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-white">Lagi menyusun daftar layar…</p>
                            <p class="text-xs text-zinc-400">AI membaca PRD untuk menentukan layar yang paling penting. Sekitar 20–40 detik.</p>
                        </div>
                    </div>

                    @if ($screens->isEmpty())
                        {{-- Empty state: what the user gets, one action, the cost --}}
                        <div x-show="! uiStarting" class="mx-auto grid max-w-3xl overflow-hidden rounded-2xl border border-white/[0.08] bg-[#100f1b] md:grid-cols-[minmax(0,1fr)_15rem]">
                            {{-- Illustration: a browser window and a phone with a sketched screen --}}
                            <div class="relative flex h-40 items-center justify-center overflow-hidden border-b border-white/[0.06] bg-[radial-gradient(circle_at_1px_1px,rgba(255,255,255,0.06)_1px,transparent_0)] bg-[length:16px_16px] md:order-last md:h-auto md:border-b-0 md:border-l" aria-hidden="true">
                                <span class="absolute h-36 w-36 rounded-full bg-violet-600/25 blur-3xl"></span>
                                <span class="absolute left-1/2 top-1/2 flex h-24 w-40 -translate-x-[72%] -translate-y-[58%] flex-col overflow-hidden rounded-lg border border-white/10 bg-[#1a1830] shadow-xl">
                                    <span class="flex h-4 shrink-0 items-center gap-1 border-b border-white/[0.06] px-1.5">
                                        <span class="h-1 w-1 rounded-full bg-white/25"></span>
                                        <span class="h-1 w-1 rounded-full bg-white/25"></span>
                                        <span class="h-1 w-1 rounded-full bg-white/25"></span>
                                    </span>
                                    <span class="flex flex-1 gap-1.5 p-1.5">
                                        <span class="flex w-7 flex-col gap-1">
                                            <span class="h-1 rounded-full bg-white/20"></span>
                                            <span class="h-1 rounded-full bg-white/10"></span>
                                            <span class="h-1 rounded-full bg-white/10"></span>
                                        </span>
                                        <span class="grid flex-1 grid-cols-2 gap-1">
                                            <span class="rounded bg-violet-500/30"></span>
                                            <span class="rounded bg-white/10"></span>
                                            <span class="col-span-2 rounded bg-white/[0.06]"></span>
                                        </span>
                                    </span>
                                </span>
                                <span class="relative ml-20 flex h-32 w-[4.25rem] rounded-[1.1rem] border border-white/15 bg-zinc-950 p-[3px] shadow-2xl">
                                    <span class="flex flex-1 flex-col gap-1 rounded-[0.9rem] bg-white p-1.5 pt-2.5">
                                        <span class="h-1 w-7 rounded-full bg-zinc-300"></span>
                                        <span class="h-9 rounded-md bg-linear-to-br from-violet-300 to-violet-100"></span>
                                        <span class="h-1 rounded-full bg-zinc-200"></span>
                                        <span class="h-1 w-3/4 rounded-full bg-zinc-200"></span>
                                        <span class="mt-auto h-3 rounded-md bg-violet-600"></span>
                                    </span>
                                </span>
                            </div>

                            <div class="flex flex-col p-6 sm:p-8">
                                <h3 class="lp-heading-font text-lg font-medium text-white sm:text-xl">Coba aplikasimu sebelum dibangun</h3>
                                <p class="mt-2 text-sm leading-relaxed text-zinc-400">Pilih perangkat, gaya, dan warna. AI lalu menggambar layar utama dari PRD ini.</p>
                                <ul class="mt-5 flex flex-col gap-2.5 text-sm text-zinc-300">
                                    @foreach (['3–5 layar utama sesuai isi PRD', 'Bisa diklik seperti aplikasi sungguhan', 'Kode HTML + Tailwind siap disalin'] as $benefit)
                                        <li class="flex items-start gap-2.5">
                                            <x-dash.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400" />
                                            {{ $benefit }}
                                        </li>
                                    @endforeach
                                </ul>
                                <div class="mt-7 flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-4">
                                    <x-dash.button variant="primary" icon="sparkles" class="w-full sm:w-auto" x-on:click="openDesign()" x-bind:disabled="busy">Pilih gaya &amp; buat tampilan</x-dash.button>
                                    <span class="inline-flex items-center justify-center gap-1.5 text-xs text-zinc-400">
                                        <img src="{{ asset('assets/icon-images/emerald-icon.png') }}" alt="" class="h-3.5 w-3.5 object-contain">
                                        Biaya <strong class="font-medium text-emerald-300">{{ $uiCostLabel }}</strong>
                                    </span>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="flex flex-col gap-4">
                            {{-- Toolbar --}}
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div role="group" aria-label="Mode tampilan" class="flex rounded-lg border border-white/10 bg-white/[0.03] p-0.5">
                                    @foreach (['prototype' => ['Coba prototype', 'mouse-pointer'], 'overview' => ['Semua layar', 'layers'], 'code' => ['Kode', 'code']] as $key => [$label, $icon])
                                        <button type="button" x-on:click="mode = @js($key)" :aria-pressed="mode === @js($key)" class="inline-flex h-8 items-center gap-1.5 rounded-md px-2.5 text-xs font-medium transition sm:px-3" :class="mode === @js($key) ? 'bg-white/[0.08] text-white' : 'text-zinc-400 hover:text-white'">
                                            <x-dash.icon :name="$icon" class="h-3.5 w-3.5" />
                                            {{ $label }}
                                        </button>
                                    @endforeach
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-dash.button size="sm" variant="ghost" icon="maximize" x-show="mode !== 'code'" x-on:click="fullscreen()" aria-label="Layar penuh" title="Layar penuh"></x-dash.button>
                                    <x-dash.button size="sm" icon="refresh" x-on:click="openDesign()" x-bind:disabled="busy">Buat ulang</x-dash.button>
                                </div>
                            </div>

                            {{-- Screens left over from a run that stopped (e.g. the page was reloaded); the running one is in the bar above --}}
                            @if ($pendingCount > 0)
                                <div x-show="! uiRunning" class="rounded-2xl border border-violet-500/20 bg-violet-500/[0.06] px-4 py-3.5">
                                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                                        <div class="flex min-w-0 flex-1 items-start gap-3">
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-violet-500/15 text-violet-300" aria-hidden="true">
                                                <x-dash.icon name="clock" class="h-4 w-4" />
                                            </span>
                                            <div class="min-w-0">
                                                <p class="text-sm font-medium text-white">{{ $pendingCount }} dari {{ $screens->count() }} layar belum {{ $screens->where('status', 'pending')->contains(fn ($item) => blank($item->code)) ? 'dibuat' : 'diperbarui' }}</p>
                                                <p class="text-xs leading-relaxed text-zinc-400">Prosesnya berhenti, misalnya karena halaman dimuat ulang. Lanjutkan tanpa biaya tambahan.</p>
                                            </div>
                                        </div>
                                        <x-dash.button size="sm" variant="primary" icon="refresh" class="w-full sm:w-auto" x-on:click="resumeScreens()" x-bind:disabled="busy">Lanjutkan</x-dash.button>
                                    </div>
                                </div>
                            @endif

                            {{-- Screen switcher: one row of pills on every width (scrolls sideways when it does not fit) --}}
                            <div x-show="mode !== 'overview'" class="flex items-center gap-4">
                                <div class="-mx-1 flex min-w-0 flex-1 gap-1.5 overflow-x-auto px-1 py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="group" aria-label="Pilih layar">
                                    @foreach ($screens as $screen)
                                        <button type="button" wire:key="pill-{{ $screen->id }}" x-on:click="selected = {{ $screen->id }}" :aria-pressed="selected === {{ $screen->id }}" class="inline-flex h-8 shrink-0 items-center gap-2 whitespace-nowrap rounded-full border px-3 text-xs font-medium transition" :class="selected === {{ $screen->id }} ? 'border-violet-500/40 bg-violet-500/10 text-white' : 'border-white/10 text-zinc-400 hover:border-white/20 hover:text-white'">
                                            @if ($screen->status === 'ready')
                                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-400" aria-hidden="true"></span>
                                            @elseif ($screen->status === 'failed')
                                                <span class="h-1.5 w-1.5 rounded-full bg-red-400" aria-hidden="true"></span>
                                            @else
                                                <span class="h-1.5 w-1.5 rounded-full" :class="generatingId === {{ $screen->id }} ? 'animate-pulse bg-violet-400' : 'bg-zinc-600'" aria-hidden="true"></span>
                                            @endif
                                            {{ $loop->iteration }}. {{ $screen->name }}
                                        </button>
                                    @endforeach
                                </div>
                                <p x-show="mode === 'prototype'" class="hidden shrink-0 items-center gap-1.5 text-xs text-zinc-400 2xl:flex">
                                    <x-dash.icon name="mouse-pointer" class="h-3.5 w-3.5 text-violet-300" />
                                    Klik di dalam layar untuk pindah halaman
                                </p>
                            </div>

                            {{-- Stage: the same frames are shown one at a time (prototype) or as a grid (overview) --}}
                            <div x-ref="stage" data-mobile="{{ $isMobile ? 1 : 0 }}" x-show="mode !== 'code'" class="invisible relative rounded-2xl border border-white/10 bg-white/[0.02] bg-[radial-gradient(circle_at_1px_1px,rgba(255,255,255,0.06)_1px,transparent_0)] bg-[length:20px_20px] p-4 [&:fullscreen]:overflow-auto [&:fullscreen]:rounded-none [&:fullscreen]:border-0 [&:fullscreen]:bg-zinc-950" :class="{ 'invisible': ! fitted }">
                                {{-- A change was sent: the prototype shows that it is being worked on --}}
                                <div x-show="sending || uiApplying" x-transition.opacity style="display: none;" class="absolute inset-0 z-20 flex justify-center rounded-2xl bg-zinc-950/60 p-4 backdrop-blur-[2px]">
                                    <div role="status" class="sticky top-1/3 flex h-fit max-w-xs flex-col items-center gap-3 self-center rounded-2xl border border-white/10 bg-[#100f1b] px-6 py-5 text-center shadow-2xl">
                                        <svg class="h-9 w-9 shrink-0 animate-spin text-violet-400" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-20" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path></svg>
                                        <p class="text-sm font-medium text-white" x-text="uiApplying ? 'Menerapkan tampilan baru…' : 'Lagi memproses perubahanmu…'"></p>
                                        <p class="text-xs leading-relaxed text-zinc-400" x-text="uiApplying ? 'Sebentar lagi selesai.' : 'Biarkan halaman ini tetap terbuka.'"></p>
                                    </div>
                                </div>
                                <p x-show="mode === 'overview'" style="display: none;" class="mb-4 text-xs text-zinc-400">Klik salah satu layar untuk melihat pilihan: coba, salin kode, atau unduh.</p>

                                <div :class="mode === 'overview' ? @js($frameGrid) : 'flex justify-center'">
                                    @foreach ($screens as $screen)
                                        <div
                                            wire:key="frame-{{ $screen->id }}"
                                            data-frame
                                            data-screen-id="{{ $screen->id }}"
                                            data-screen-slug="{{ $screen->slug }}"
                                            data-screen-name="{{ $screen->name }}"
                                            data-screen-status="{{ $screen->status }}"
                                            data-screen-built="{{ filled($screen->code) ? 1 : 0 }}"
                                            x-data="{ vw: 0 }"
                                            x-show="mode === 'overview' || selected === {{ $screen->id }}"
                                            class="relative min-w-0"
                                            :class="mode === 'overview' ? 'w-full' : 'flex w-full justify-center'"
                                        >
                                          {{-- Layout box of the scaled phone (empty style for web and overview) --}}
                                          <div :class="mode === 'overview' ? '' : 'w-full'" :style="deviceBox({{ $isMobile ? 'true' : 'false' }})">
                                            <div
                                                :class="mode === 'overview'
                                                    ? 'cursor-pointer rounded-2xl border p-2 transition ' + (selected === {{ $screen->id }} ? 'border-violet-500/50 bg-violet-500/[0.06] ring-2 ring-violet-500/20' : 'border-white/10 bg-zinc-950/60 hover:border-white/25')
                                                    : @js($devicePrototype)"
                                                :style="deviceStyle({{ $isMobile ? 'true' : 'false' }})"
                                                x-on:click="if (mode === 'overview') selected = {{ $screen->id }}"
                                                x-on:keydown.enter="if (mode === 'overview') selected = {{ $screen->id }}"
                                                :tabindex="mode === 'overview' ? 0 : -1"
                                                :role="mode === 'overview' ? 'button' : null"
                                                :aria-label="mode === 'overview' ? @js('Pilih layar ' . $screen->name) : null"
                                            >
                                                @unless ($isMobile)
                                                    {{-- Browser window bar --}}
                                                    <div x-show="mode === 'prototype'" class="flex h-11 items-center gap-3 rounded-t-xl border border-b-0 border-white/10 bg-[#1a1a1f] px-3.5" aria-hidden="true">
                                                        <span class="flex gap-1.5">
                                                            <span class="h-3 w-3 rounded-full bg-[#ff5f57]/80"></span>
                                                            <span class="h-3 w-3 rounded-full bg-[#febc2e]/80"></span>
                                                            <span class="h-3 w-3 rounded-full bg-[#28c840]/80"></span>
                                                        </span>
                                                        <span class="mx-auto flex h-7 w-full max-w-md min-w-0 items-center justify-center gap-1.5 rounded-lg bg-white/[0.06] px-3 text-[11px] text-zinc-400">
                                                            <x-dash.icon name="lock" class="h-3 w-3 shrink-0" />
                                                            <span class="truncate">{{ $appHost }}/{{ $screen->slug }}</span>
                                                        </span>
                                                        <span class="w-[3.25rem]"></span>
                                                    </div>
                                                @endunless

                                                {{-- Screen --}}
                                                <div
                                                    x-init="new ResizeObserver(() => { vw = $el.clientWidth }).observe($el)"
                                                    class="relative flex flex-col overflow-hidden bg-white"
                                                    :class="mode === 'overview' ? 'rounded-lg' : @js($screenPrototype)"
                                                    :style="viewportStyle(vw, {{ $frameW }}, {{ $frameH }}, {{ $isMobile ? 'true' : 'false' }})"
                                                >
                                                    @if ($isMobile)
                                                        {{-- iPhone status bar with Dynamic Island --}}
                                                        <div x-show="mode === 'prototype'" :style="frameBg[{{ $screen->id }}] ? 'background-color:' + frameBg[{{ $screen->id }}] : ''" class="relative flex h-[50px] shrink-0 items-center justify-between px-8 pt-1 text-[15px] font-semibold tracking-tight text-black" aria-hidden="true">
                                                            <span class="w-16 text-center">9:41</span>
                                                            <span class="absolute left-1/2 top-[11px] h-[31px] w-[112px] -translate-x-1/2 rounded-full bg-black"></span>
                                                            <span class="flex w-16 items-center justify-center gap-1.5">
                                                                <svg class="h-3 w-[18px]" viewBox="0 0 18 12" fill="currentColor"><rect x="0" y="8" width="3" height="4" rx="1"/><rect x="5" y="5.5" width="3" height="6.5" rx="1"/><rect x="10" y="3" width="3" height="9" rx="1"/><rect x="15" y="0" width="3" height="12" rx="1"/></svg>
                                                                <svg class="h-3 w-4" viewBox="0 0 16 12" fill="currentColor"><path d="M8 2.6c2.2 0 4.2.9 5.7 2.3l1.1-1.1A9.6 9.6 0 0 0 8 1 9.6 9.6 0 0 0 1.2 3.8l1.1 1.1A8 8 0 0 1 8 2.6Zm0 3.2c1.3 0 2.5.5 3.4 1.3l1.1-1.1A6.4 6.4 0 0 0 8 4.2c-1.7 0-3.3.6-4.5 1.8l1.1 1.1c.9-.8 2.1-1.3 3.4-1.3Zm0 3.2c-.5 0-.9.2-1.2.5L8 10.7l1.2-1.2c-.3-.3-.7-.5-1.2-.5Z"/></svg>
                                                                <svg class="h-3 w-[26px]" viewBox="0 0 26 12" fill="none"><rect x=".5" y=".5" width="22" height="11" rx="3.5" stroke="currentColor" opacity=".4"/><rect x="2" y="2" width="19" height="8" rx="2" fill="currentColor"/><path d="M24 4v4c.8-.3 1.3-1.1 1.3-2S24.8 4.3 24 4Z" fill="currentColor" opacity=".4"/></svg>
                                                            </span>
                                                        </div>
                                                    @endif

                                                    <div class="relative min-h-0 flex-1">
                                                        @if (filled($screen->code))
                                                            <div :style="innerStyle(vw, {{ $frameW }}, {{ $frameH }})">
                                                                <iframe
                                                                    data-screen-frame
                                                                    src="{{ route('projects.screens.preview', [$project->slug, $screen->id]) }}?v={{ \App\Services\ProjectStudio::previewVersion($screen) }}"
                                                                    sandbox="allow-scripts"
                                                                    referrerpolicy="no-referrer"
                                                                    title="Tampilan {{ $screen->name }}"
                                                                    class="block h-full w-full border-0 bg-white"
                                                                ></iframe>
                                                            </div>
                                                            {{-- A change from the chat: the old version stays visible until the new one is ready --}}
                                                            @if ($screen->status !== 'ready')
                                                                <div x-show="generatingId === {{ $screen->id }}" style="display: none;" role="status" class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-zinc-950/60 p-4 text-center backdrop-blur-[2px]">
                                                                    <svg class="h-9 w-9 shrink-0 animate-spin text-violet-400" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-20" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path></svg>
                                                                    <p class="text-sm font-medium text-[#fff]">Layar ini sedang diperbarui…</p>
                                                                    <p class="text-xs text-[#d4d4d8]">Sekitar 1 menit</p>
                                                                </div>
                                                                <div x-show="generatingId !== {{ $screen->id }}" class="pointer-events-none absolute inset-x-3 top-3 flex justify-center">
                                                                    <div class="pointer-events-auto flex min-h-9 items-center gap-2 rounded-full bg-zinc-900/95 px-4 py-1.5 text-xs font-medium text-white shadow-lg">
                                                                        <span x-show="generatingId !== {{ $screen->id }} && isQueued({{ $screen->id }})" style="display: none;">Menunggu giliran…</span>
                                                                        <span x-show="generatingId !== {{ $screen->id }} && ! isQueued({{ $screen->id }})" class="flex items-center gap-3">
                                                                            {{ $screen->status === 'failed' ? 'Layar ini gagal diperbarui' : 'Layar ini belum diperbarui' }}
                                                                            <button type="button" x-on:click.stop="queueScreens([{{ $screen->id }}])" :disabled="sending || uiStarting" class="rounded-full bg-violet-600 px-3 py-1 text-white transition hover:bg-violet-500 disabled:opacity-50">{{ $screen->status === 'failed' ? 'Coba lagi' : 'Perbarui' }}</button>
                                                                        </span>
                                                                    </div>
                                                                </div>
                                                            @endif
                                                        @elseif ($screen->status === 'failed')
                                                            <div class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-zinc-50 p-4 text-center">
                                                                {{-- Being rebuilt / waiting in the queue / failed with a retry button --}}
                                                                <template x-if="generatingId === {{ $screen->id }}">
                                                                    <div class="flex flex-col items-center gap-3">
                                                                        <svg class="h-7 w-7 animate-spin text-violet-500" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-20" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path></svg>
                                                                        <p class="text-sm font-medium text-zinc-700">Sedang dibuat ulang… ±1 menit</p>
                                                                    </div>
                                                                </template>
                                                                <template x-if="generatingId !== {{ $screen->id }} && isQueued({{ $screen->id }})">
                                                                    <div class="flex flex-col items-center gap-3 text-zinc-400">
                                                                        <x-dash.icon name="clock" class="h-6 w-6" />
                                                                        <p class="text-sm font-medium text-zinc-700">Menunggu giliran…</p>
                                                                    </div>
                                                                </template>
                                                                <template x-if="generatingId !== {{ $screen->id }} && ! isQueued({{ $screen->id }})">
                                                                    <div class="flex flex-col items-center gap-3">
                                                                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-red-50 text-red-500">
                                                                            <x-dash.icon name="alert" class="h-5 w-5" />
                                                                        </span>
                                                                        <div>
                                                                            <p class="text-sm font-medium text-zinc-900">Layar ini gagal dibuat</p>
                                                                            <p class="mt-0.5 text-xs text-zinc-500">Server AI sedang sibuk. Coba lagi, gratis.</p>
                                                                        </div>
                                                                        <button type="button" x-on:click.stop="queueScreens([{{ $screen->id }}])" :disabled="uiStarting" class="inline-flex h-10 items-center gap-1.5 rounded-lg bg-violet-600 px-4 text-sm font-medium text-white transition hover:bg-violet-500 disabled:opacity-50">
                                                                            <x-dash.icon name="refresh" class="h-4 w-4" />
                                                                            Coba lagi
                                                                        </button>
                                                                    </div>
                                                                </template>
                                                            </div>
                                                        @else
                                                            <div class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-zinc-50 p-4 text-center">
                                                                <span x-show="generatingId === {{ $screen->id }}">
                                                                    <svg class="h-7 w-7 animate-spin text-violet-500" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-20" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path></svg>
                                                                </span>
                                                                <span x-show="generatingId !== {{ $screen->id }}" class="text-zinc-400">
                                                                    <x-dash.icon name="clock" class="h-6 w-6" />
                                                                </span>
                                                                <p class="text-sm font-medium text-zinc-700" x-text="generatingId === {{ $screen->id }} ? 'Sedang dibuat… ±1 menit' : (uiRunning ? 'Menunggu giliran…' : 'Belum dibuat')"></p>
                                                            </div>
                                                        @endif
                                                    </div>

                                                    @if ($isMobile)
                                                        {{-- Home indicator --}}
                                                        <div x-show="mode === 'prototype'" class="flex h-[26px] shrink-0 items-center justify-center bg-white" aria-hidden="true">
                                                            <span class="h-[5px] w-[134px] rounded-full bg-black"></span>
                                                        </div>
                                                    @endif
                                                </div>

                                                {{-- Overview caption and actions of the selected frame --}}
                                                <div x-show="mode === 'overview'" style="display: none;" class="px-1 pb-0.5 pt-2.5">
                                                    <div class="flex items-center justify-between gap-2">
                                                        <p class="truncate text-xs font-medium text-white">{{ $loop->iteration }}. {{ $screen->name }}</p>
                                                        <x-dash.badge :variant="$screenStatus[$screen->status]['variant'] ?? 'neutral'" class="shrink-0">{{ $screenStatus[$screen->status]['label'] ?? $screen->status }}</x-dash.badge>
                                                    </div>
                                                    @if (filled($screen->code))
                                                        <div x-show="selected === {{ $screen->id }}" class="mt-2 grid grid-cols-2 gap-1.5">
                                                            <button type="button" x-on:click.stop="mode = 'prototype'" class="inline-flex h-8 items-center justify-center gap-1.5 rounded-lg bg-violet-600 text-[11px] font-medium text-white transition hover:bg-violet-500">
                                                                <x-dash.icon name="mouse-pointer" class="h-3 w-3" /> Coba
                                                            </button>
                                                            <button type="button" x-on:click.stop="mode = 'code'" class="inline-flex h-8 items-center justify-center gap-1.5 rounded-lg border border-white/10 bg-white/[0.04] text-[11px] font-medium text-zinc-200 transition hover:bg-white/[0.08]">
                                                                <x-dash.icon name="code" class="h-3 w-3" /> Lihat kode
                                                            </button>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                          </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            {{-- Code --}}
                            <div x-show="mode === 'code'" style="display: none;" class="overflow-hidden rounded-2xl border border-white/10 bg-[#0b0a14]">
                                @foreach ($screens as $screen)
                                    <div wire:key="code-{{ $screen->id }}" x-show="selected === {{ $screen->id }}">
                                        <div class="flex items-center justify-between gap-3 border-b border-white/5 bg-white/[0.02] px-4 py-2.5">
                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-violet-500/15 text-violet-300">
                                                    <x-dash.icon name="code" class="h-3.5 w-3.5" />
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="truncate text-xs font-medium text-white">{{ $loop->iteration }}. {{ $screen->name }}</p>
                                                    <p class="truncate font-mono text-[11px] text-zinc-400">{{ $screen->slug }}.html · HTML + Tailwind CSS</p>
                                                </div>
                                            </div>
                                            @if (filled($screen->code))
                                                {{-- Copy sits right on the code; it turns into a check once the code is on the clipboard --}}
                                                <button
                                                    type="button"
                                                    x-data="{ copied: false }"
                                                    x-on:click="copyCode({{ $screen->id }}).then(() => { copied = true; setTimeout(() => copied = false, 2000); }).catch(() => {})"
                                                    :aria-label="copied ? 'Kode tersalin' : @js('Salin kode ' . $screen->name)"
                                                    class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border px-3 text-xs font-medium transition"
                                                    :class="copied ? 'border-emerald-500/30 bg-emerald-500/15 text-emerald-300' : 'border-white/10 bg-white/[0.04] text-zinc-200 hover:border-white/20 hover:bg-white/[0.08]'"
                                                >
                                                    <span x-show="! copied" class="flex"><x-dash.icon name="copy" class="h-3.5 w-3.5" /></span>
                                                    <span x-show="copied" style="display: none;" class="flex"><x-dash.icon name="check" class="h-3.5 w-3.5" /></span>
                                                    <span x-text="copied ? 'Tersalin' : 'Salin kode'">Salin kode</span>
                                                </button>
                                            @endif
                                        </div>
                                        @if (filled($screen->code))
                                            <pre id="screen-code-{{ $screen->id }}" class="custom-scrollbar max-h-[70vh] select-text overflow-auto whitespace-pre-wrap break-words p-4 font-mono text-xs leading-relaxed text-zinc-300"><code>{{ $screen->code }}</code></pre>
                                        @else
                                            <p class="p-6 text-sm text-zinc-400">Kode muncul setelah layar ini selesai dibuat.</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </section>

                {{-- TAB: TECH STACK --}}
                <section id="panel-techstack" role="tabpanel" aria-labelledby="tab-techstack" tabindex="0" x-show="tab === 'techstack'" style="display: none;" class="@container rounded-2xl">
                    <h2 class="sr-only">Tech stack</h2>
                    @if ($techStacks->isNotEmpty())
                        <div class="grid gap-3 @xl:grid-cols-2 @4xl:grid-cols-3">
                            @foreach ($techStacks as $tech)
                                <article wire:key="tech-{{ $tech->id }}" class="flex gap-4 rounded-2xl border border-white/10 bg-white/[0.02] p-4 transition-colors hover:border-white/20 sm:p-5">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-white/10 bg-white/[0.04] text-lg" x-data="{ failed: false }">
                                        @if ($tech->logo_url)
                                            <img src="{{ $tech->logo_url }}" alt="" loading="lazy" class="h-6 w-6 object-contain" x-show="! failed" x-on:error="failed = true">
                                            <span x-show="failed" x-cloak aria-hidden="true">{{ $tech->icon ?: '⚙️' }}</span>
                                        @else
                                            <span aria-hidden="true">{{ $tech->icon ?: '⚙️' }}</span>
                                        @endif
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400">{{ $tech->layer }}</p>
                                        <h3 class="mt-0.5 break-words text-sm font-medium text-white">{{ $tech->name }}</h3>
                                        @if ($tech->description)
                                            <p class="mt-1.5 break-words text-xs leading-relaxed text-zinc-400">{{ $tech->description }}</p>
                                        @endif
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    @else
                        <x-dash.empty-state icon="layers" title="Tech stack belum ada" description="Minta lewat chat, misalnya “Susun tech stack untuk proyek ini”." />
                    @endif
                </section>

                {{-- TAB: ROADMAP (work plan: milestones with their tasks; older projects: a numbered list) --}}
                <section id="panel-roadmap" role="tabpanel" aria-labelledby="tab-roadmap" tabindex="0" x-show="tab === 'roadmap'" style="display: none;" class="mx-auto max-w-4xl rounded-2xl">
                    <h2 class="sr-only">Roadmap</h2>
                    @if ($roadmaps->isNotEmpty())
                        @if ($plan['detailed'])
                            <dl class="mb-6 grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-5">
                                @foreach ($planStats as [$statLabel, $statValue])
                                    <div class="min-w-0 rounded-xl border border-white/10 bg-white/[0.02] px-3.5 py-3">
                                        <dt class="truncate text-[11px] text-zinc-400">{{ $statLabel }}</dt>
                                        <dd class="mt-0.5 text-base font-semibold tabular-nums text-white">{{ $statValue }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif

                        <div class="flex flex-col gap-8">
                            @foreach ($plan['groups'] as $group)
                                @php
                                    $groupMilestone = $group['milestone'];
                                @endphp
                                <div wire:key="milestone-{{ $groupMilestone?->id ?? 'rest' }}">
                                    @if ($groupMilestone)
                                        <header class="mb-4 rounded-2xl border border-violet-500/15 bg-violet-500/[0.04] p-4 sm:p-5">
                                            <div class="flex min-w-0 flex-wrap items-center gap-x-2.5 gap-y-1.5">
                                                @if ($groupMilestone->code)
                                                    <x-dash.badge variant="violet" class="shrink-0 font-mono">
                                                        <x-dash.icon name="flag" class="h-3 w-3" />
                                                        {{ $groupMilestone->code }}
                                                    </x-dash.badge>
                                                @endif
                                                <h3 class="min-w-0 break-words text-sm font-semibold text-white">{{ $groupMilestone->name }}</h3>
                                            </div>
                                            <p class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-zinc-400">
                                                @if ($groupMilestone->deadline_day)
                                                    <span>Target hari ke-{{ $groupMilestone->deadline_day }}</span>
                                                @endif
                                                <span>{{ $group['tasks']->count() }} task{{ $group['hours'] > 0 ? ' · ' . $hoursLabel($group['hours']) . ' jam' : '' }}</span>
                                            </p>
                                            @if ($groupMilestone->goal)
                                                <p class="mt-2 break-words text-xs leading-relaxed text-zinc-400"><span class="font-medium text-zinc-300">Selesai saat:</span> {{ $groupMilestone->goal }}</p>
                                            @endif
                                        </header>
                                    @elseif (count($plan['groups']) > 1)
                                        <h3 class="mb-4 text-sm font-semibold text-white">Task lainnya</h3>
                                    @endif

                                    <ol class="flex flex-col">
                                        @foreach ($group['tasks'] as $step)
                                            @php
                                                $stepBlocks = filled($step->code) ? ($plan['blocks'][$step->code] ?? []) : [];
                                            @endphp
                                            <li wire:key="step-{{ $step->id }}" class="relative flex gap-3 pb-4 last:pb-0 sm:gap-4">
                                                @unless ($loop->last)
                                                    <span @class([
                                                        'absolute bottom-1 w-px -translate-x-1/2 bg-white/10',
                                                        'left-6 top-8' => filled($step->code),
                                                        'left-4 top-9' => blank($step->code),
                                                    ]) aria-hidden="true"></span>
                                                @endunless
                                                @if (filled($step->code))
                                                    <span class="relative flex h-7 w-12 shrink-0 items-center justify-center rounded-full border border-violet-500/30 bg-[#100f1b] font-mono text-[11px] font-semibold text-violet-200">{{ $step->code }}</span>
                                                @else
                                                    <span @class([
                                                        'relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full border text-xs font-semibold tabular-nums',
                                                        'border-violet-500/40 bg-violet-500/15 text-violet-200' => $loop->first,
                                                        'border-white/10 bg-[#100f1b] text-zinc-400' => ! $loop->first,
                                                    ])>{{ $loop->iteration }}</span>
                                                @endif
                                                <div class="min-w-0 flex-1 rounded-2xl border border-white/10 bg-white/[0.02] p-4 sm:p-5">
                                                    <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                                                        <{{ $taskHeading }} class="flex min-w-0 items-start gap-2 text-sm font-medium text-white">
                                                            @if ($step->priority)
                                                                <x-dash.icon name="star" class="mt-0.5 h-3.5 w-3.5 shrink-0 fill-current text-amber-300" />
                                                                <span class="sr-only">Prioritas tinggi:</span>
                                                            @endif
                                                            @if ($step->icon)
                                                                <span class="shrink-0" aria-hidden="true">{{ $step->icon }}</span>
                                                            @endif
                                                            <span class="min-w-0 break-words">{{ $step->title }}</span>
                                                        </{{ $taskHeading }}>
                                                        @if ($step->allocated_hours || $step->time)
                                                            <div class="flex shrink-0 flex-wrap gap-1.5">
                                                                @if ($step->allocated_hours)
                                                                    <x-dash.badge>
                                                                        <x-dash.icon name="clock" class="h-3 w-3" />
                                                                        {{ $hoursLabel($step->allocated_hours) }} jam
                                                                    </x-dash.badge>
                                                                @endif
                                                                @if ($step->time)
                                                                    <x-dash.badge>
                                                                        <x-dash.icon :name="$plan['detailed'] ? 'calendar' : 'clock'" class="h-3 w-3" />
                                                                        {{ $step->time }}
                                                                    </x-dash.badge>
                                                                @endif
                                                            </div>
                                                        @endif
                                                    </div>

                                                    @if ($step->assignee_role || ! empty($step->tags) || ! empty($step->requirement_refs))
                                                        <div class="mt-3 flex flex-wrap gap-1.5">
                                                            @if ($step->assignee_role)
                                                                <x-dash.badge class="max-w-full">
                                                                    <x-dash.icon name="user" class="h-3 w-3 shrink-0" />
                                                                    <span class="truncate">{{ $step->assignee_role }}</span>
                                                                </x-dash.badge>
                                                            @endif
                                                            @foreach ((array) $step->tags as $tag)
                                                                <x-dash.badge class="max-w-full"><span class="truncate">#{{ $tag }}</span></x-dash.badge>
                                                            @endforeach
                                                            @if (! empty($step->requirement_refs))
                                                                <x-dash.badge variant="violet" class="max-w-full"><span class="break-words">Memenuhi {{ implode(', ', $step->requirement_refs) }}</span></x-dash.badge>
                                                            @endif
                                                        </div>
                                                    @endif

                                                    @if ($step->description)
                                                        <p class="mt-3 whitespace-pre-line break-words text-xs leading-relaxed text-zinc-400">{{ $step->description }}</p>
                                                    @endif

                                                    @if (! empty($step->sub_tasks))
                                                        <div class="mt-3">
                                                            <p class="text-[11px] font-medium text-zinc-400">Sub-task</p>
                                                            <ul class="mt-1.5 flex flex-col gap-1.5">
                                                                @foreach ($step->sub_tasks as $subTask)
                                                                    <li class="flex items-start gap-2 text-xs leading-relaxed text-zinc-300">
                                                                        <span class="mt-0.5 h-3.5 w-3.5 shrink-0 rounded border border-white/20" aria-hidden="true"></span>
                                                                        <span class="min-w-0 break-words">{{ $subTask }}</span>
                                                                    </li>
                                                                @endforeach
                                                            </ul>
                                                        </div>
                                                    @endif

                                                    @if (! empty($step->blocked_by) || $stepBlocks !== [])
                                                        <div class="mt-3 flex flex-wrap gap-1.5 border-t border-white/5 pt-3">
                                                            @if (! empty($step->blocked_by))
                                                                <x-dash.badge variant="amber">
                                                                    <x-dash.icon name="lock" class="h-3 w-3" />
                                                                    Diblokir oleh {{ implode(', ', $step->blocked_by) }}
                                                                </x-dash.badge>
                                                            @endif
                                                            @if ($stepBlocks !== [])
                                                                <x-dash.badge>
                                                                    <x-dash.icon name="arrow-right" class="h-3 w-3" />
                                                                    Memblokir {{ implode(', ', $stepBlocks) }}
                                                                </x-dash.badge>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </div>
                                            </li>
                                        @endforeach
                                    </ol>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <x-dash.empty-state icon="list-checks" title="Roadmap belum ada" description="Minta lewat chat, misalnya “Buatkan langkah-langkah pengerjaannya”." />
                    @endif
                </section>

                {{-- TAB: DATABASE SCHEMA --}}
                <section id="panel-schema" role="tabpanel" aria-labelledby="tab-schema" tabindex="0" x-show="tab === 'schema'" style="display: none;" class="flex flex-col gap-3 rounded-2xl">
                    <h2 class="sr-only">Skema database</h2>
                    @forelse ($dbSchemas as $table)
                        <article wire:key="table-{{ $table->id }}" class="@container overflow-hidden rounded-2xl border border-white/10 bg-white/[0.02]">
                            <header class="flex items-start justify-between gap-3 border-b border-white/5 px-4 py-3.5 sm:px-5">
                                <div class="flex min-w-0 items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-violet-500/20 bg-violet-500/10 text-violet-300">
                                        <x-dash.icon name="database" class="h-4 w-4" />
                                    </span>
                                    <div class="min-w-0">
                                        <h3 class="break-all font-mono text-sm font-medium text-white">{{ $table->table_name }}</h3>
                                        @if ($table->table_desc)
                                            <p class="mt-0.5 break-words text-xs leading-relaxed text-zinc-400">{{ $table->table_desc }}</p>
                                        @endif
                                    </div>
                                </div>
                                <span class="shrink-0 pt-1 text-[11px] text-zinc-400">{{ $table->columns->count() }} kolom</span>
                            </header>

                            @if ($table->columns->isNotEmpty())
                                {{-- Stacked rows on narrow cards, a 4-column table on wide ones --}}
                                <div role="table" aria-label="Kolom tabel {{ $table->table_name }}" class="text-xs">
                                    <div role="rowgroup" class="hidden @2xl:block">
                                        <div role="row" class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_6.5rem_minmax(0,2fr)] gap-4 border-b border-white/5 bg-white/[0.02] px-5 py-2.5 text-[11px] font-medium uppercase tracking-wider text-zinc-400">
                                            <span role="columnheader">Kolom</span>
                                            <span role="columnheader">Tipe data</span>
                                            <span role="columnheader">Status</span>
                                            <span role="columnheader">Keterangan</span>
                                        </div>
                                    </div>
                                    <div role="rowgroup" class="divide-y divide-white/5">
                                        @foreach ($table->columns as $column)
                                            <div role="row" wire:key="column-{{ $column->id }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 px-4 py-3 transition-colors hover:bg-white/[0.02] sm:px-5 @2xl:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_6.5rem_minmax(0,2fr)] @2xl:gap-4 @2xl:py-2.5">
                                                <span role="cell" class="order-1 break-all font-mono font-medium text-white @2xl:order-none">{{ $column->name }}</span>
                                                <span role="cell" class="order-3 col-span-2 break-all font-mono text-violet-300 @2xl:order-none @2xl:col-span-1">{{ $column->type }}</span>
                                                <span role="cell" class="order-2 justify-self-end @2xl:order-none @2xl:justify-self-start">
                                                    <x-dash.badge>{{ $columnStatus($column->nullable) }}</x-dash.badge>
                                                </span>
                                                <span role="cell" class="order-4 col-span-2 break-words leading-relaxed text-zinc-400 @2xl:order-none @2xl:col-span-1">{{ $column->desc ?: '—' }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                <p class="px-4 py-4 text-xs text-zinc-400 sm:px-5">Belum ada kolom untuk tabel ini.</p>
                            @endif
                        </article>
                    @empty
                        <x-dash.empty-state icon="database" title="Skema database belum ada" description="Minta lewat chat, misalnya “Rancang tabel database-nya”." />
                    @endforelse
                </section>

                {{-- TAB: COSTS --}}
                <section id="panel-costs" role="tabpanel" aria-labelledby="tab-costs" tabindex="0" x-show="tab === 'costs'" style="display: none;" class="@container flex flex-col gap-3 rounded-2xl">
                    <h2 class="sr-only">Biaya</h2>

                    <div class="flex flex-col gap-4 rounded-2xl border border-violet-500/20 bg-linear-to-br from-violet-500/10 via-violet-500/[0.03] to-transparent p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                        <div class="min-w-0">
                            <h3 class="text-sm font-medium text-white">Estimasi biaya rilis pertama</h3>
                            <p class="mt-1 max-w-md text-xs leading-relaxed text-zinc-400">Biaya sekali bayar ditambah biaya bulanan untuk bulan pertama.</p>
                        </div>
                        <div class="shrink-0 sm:text-right">
                            @if ($firstDeploymentCost > 0)
                                <p class="lp-heading-font text-2xl font-semibold tabular-nums text-white sm:text-3xl">{{ $rupiah($firstDeploymentCost) }}</p>
                            @else
                                <p class="lp-heading-font text-2xl font-semibold text-emerald-300 sm:text-3xl">Gratis</p>
                                <p class="mt-1 text-xs text-zinc-400">Bisa jalan pakai layanan free tier.</p>
                            @endif
                        </div>
                    </div>

                    <div class="grid gap-3 @3xl:grid-cols-2">
                        @foreach ([
                            ['title' => 'Biaya sekali bayar', 'icon' => 'wallet', 'items' => $oneTimeCosts, 'recurring' => false, 'empty' => 'Tidak ada biaya awal tambahan.'],
                            ['title' => 'Biaya bulanan', 'icon' => 'refresh', 'items' => $recurringCosts, 'recurring' => true, 'empty' => 'Tidak ada biaya bulanan wajib.'],
                        ] as $group)
                            <div class="flex flex-col overflow-hidden rounded-2xl border border-white/10 bg-white/[0.02]">
                                <div class="flex items-center gap-2.5 border-b border-white/5 px-5 py-3.5">
                                    <span class="flex h-7 w-7 items-center justify-center rounded-lg border border-white/10 bg-white/[0.04] text-zinc-300">
                                        <x-dash.icon :name="$group['icon']" class="h-3.5 w-3.5" />
                                    </span>
                                    <h3 class="text-sm font-medium text-white">{{ $group['title'] }}</h3>
                                </div>
                                @if ($group['items']->isNotEmpty())
                                    <ul class="flex-1 divide-y divide-white/5 px-5">
                                        @foreach ($group['items'] as $cost)
                                            <li wire:key="cost-{{ $cost->id }}" class="flex items-start justify-between gap-4 py-3 text-sm">
                                                <span class="min-w-0 break-words text-zinc-300">{{ $cost->name }}</span>
                                                @if ($group['recurring'] && (float) $cost->price <= 0)
                                                    <span class="shrink-0 text-right font-medium text-emerald-300">Gratis</span>
                                                @else
                                                    <span class="shrink-0 text-right font-medium tabular-nums text-white">{{ $rupiah($cost->price) }}@if ($group['recurring'])<span class="font-normal text-zinc-400"> /bln</span>@endif</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                    <div class="flex items-center justify-between gap-4 border-t border-white/5 bg-white/[0.02] px-5 py-3 text-xs">
                                        <span class="text-zinc-400">{{ $group['recurring'] ? 'Total per bulan' : 'Total' }}</span>
                                        <span class="font-medium tabular-nums text-zinc-200">{{ $rupiah($group['items']->sum(fn ($cost) => (float) $cost->price)) }}</span>
                                    </div>
                                @else
                                    <p class="px-5 py-4 text-xs text-zinc-400">{{ $group['empty'] }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>

                {{-- TAB: EXPORT TO AI --}}
                <section id="panel-export" role="tabpanel" aria-labelledby="tab-export" tabindex="0" x-show="tab === 'export'" style="display: none;" class="@container flex flex-col gap-3 rounded-2xl">
                    <h2 class="sr-only">Ekspor ke AI</h2>

                    {{-- Source of the downloadable context file (read with textContent) --}}
                    <div x-ref="aiContextSource" class="hidden" aria-hidden="true">{{ $aiContext }}</div>

                    {{-- One card: the file and its download, how to use it, then the public link as the alternative --}}
                    <div class="max-w-4xl divide-y divide-white/[0.06] rounded-2xl border border-white/10 bg-white/[0.02]">
                        <div class="flex flex-col gap-4 p-5 sm:p-6 @xl:flex-row @xl:items-start @xl:justify-between">
                            <div class="min-w-0">
                                <h3 class="text-sm font-medium text-white">File konteks untuk asisten AI</h3>
                                <p class="mt-1 text-xs leading-relaxed text-zinc-400">Satu file Markdown yang memuat PRD, tech stack, skema database, roadmap, dan estimasi biaya proyek. Dapat digunakan di Cursor, VS Code, Windsurf, Claude, maupun ChatGPT.</p>
                            </div>
                            <x-dash.button variant="primary" icon="download" x-on:click="downloadText(contextFilename, $refs.aiContextSource.textContent)">Unduh file</x-dash.button>
                        </div>

                        <div class="p-5 sm:p-6">
                            <h3 class="text-xs font-medium text-zinc-300">Cara menggunakan</h3>
                            <ol class="mt-4 flex flex-col gap-5">
                                <li class="flex gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-white/[0.06] text-[11px] font-semibold text-zinc-300" aria-hidden="true">1</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[13px] leading-6 text-zinc-200">Simpan file berikut di folder utama proyek.</p>
                                        <x-dash.copy-field class="mt-2" :value="$contextFilename" label="nama file" />
                                    </div>
                                </li>
                                <li class="flex gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-white/[0.06] text-[11px] font-semibold text-zinc-300" aria-hidden="true">2</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[13px] leading-6 text-zinc-200">Kirim perintah berikut kepada asisten AI.</p>
                                        <x-dash.copy-field class="mt-2" :value="$agentPrompt" label="perintah" :mono="false" />
                                    </div>
                                </li>
                            </ol>
                        </div>

                        <div class="p-5 sm:p-6">
                            <h3 class="text-sm font-medium text-white">Tautan publik</h3>
                            <p class="mt-1 text-xs leading-relaxed text-zinc-400">Untuk asisten AI berbasis web, kirimkan tautan ini agar spesifikasi dapat dibaca langsung dalam format Markdown.</p>
                            <x-dash.copy-field class="mt-3" :value="$shareUrl" label="tautan publik" />
                            <p class="mt-2 flex items-start gap-1.5 text-[11px] leading-relaxed text-zinc-400">
                                <x-dash.icon name="info" class="mt-px h-3.5 w-3.5 shrink-0" />
                                Siapa pun yang memiliki tautan ini dapat membaca spesifikasi proyek.
                            </p>
                        </div>
                    </div>
                </section>
            </div>
        </section>
    </div>

    {{-- ============================== MODALS ============================== --}}

    {{-- DESIGN PICKER: shown before every UI generation (first time and "Buat ulang") --}}
    @php
        // Style presets of config/ui_generation.php; each one gets its own mini preview below
        $stylePreviews = ['auto' => ['label' => 'Pilihan AI', 'hint' => 'AI memilih gaya yang paling cocok dengan PRD']];
        foreach (config('ui_generation.styles') as $key => $preset) {
            $stylePreviews[$key] = ['label' => $preset['label'], 'hint' => $preset['hint']];
        }
        $colorNames = ['indigo' => 'Indigo', 'violet' => 'Ungu', 'blue' => 'Biru', 'teal' => 'Teal', 'emerald' => 'Hijau', 'amber' => 'Kuning', 'orange' => 'Oranye', 'rose' => 'Merah muda'];
    @endphp
    <div x-show="designOpen" x-transition.opacity style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm">
        <div class="absolute inset-0" x-on:click="designOpen = false" aria-hidden="true"></div>
        <div x-trap.noscroll="designOpen" role="dialog" aria-modal="true" aria-labelledby="design-modal-title" class="relative flex max-h-[calc(100dvh_-_2rem)] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
            <div class="flex shrink-0 items-start justify-between gap-4 border-b border-white/5 px-6 py-4">
                <div class="min-w-0">
                    <h2 id="design-modal-title" class="lp-heading-font text-lg font-medium text-white">{{ $screens->isEmpty() ? 'Atur tampilan aplikasimu' : 'Buat ulang tampilan' }}</h2>
                    <p class="mt-0.5 text-xs leading-relaxed text-zinc-400">
                        Pilih yang kamu suka, AI menyesuaikan desainnya dengan pilihanmu dan isi PRD.
                        @if ($screens->isNotEmpty()) Tampilan yang sekarang akan diganti. @endif
                    </p>
                </div>
            </div>

            <div class="custom-scrollbar min-h-0 flex-1 space-y-7 overflow-y-auto p-6">
                {{-- 1. Device --}}
                <section>
                    <h3 class="mb-3 flex items-center gap-2 text-sm font-medium text-white">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-violet-500/20 text-[10px] font-semibold text-violet-200">1</span>
                        Untuk perangkat apa?
                    </h3>
                    @include('livewire.partials.platform-picker', ['recommended' => $recommendedPlatform])
                </section>

                {{-- 2. Style --}}
                <section>
                    <h3 class="mb-3 flex items-center gap-2 text-sm font-medium text-white">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-violet-500/20 text-[10px] font-semibold text-violet-200">2</span>
                        Mau gaya seperti apa?
                    </h3>
                    <div role="radiogroup" aria-label="Gaya tampilan" class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                        @foreach ($stylePreviews as $key => $style)
                            <button
                                type="button"
                                role="radio"
                                x-on:click="styleChoice = @js($key)"
                                :aria-checked="styleChoice === @js($key)"
                                class="relative flex flex-col overflow-hidden rounded-xl border text-left transition"
                                :class="styleChoice === @js($key) ? 'border-violet-500/70 bg-violet-500/[0.08] ring-2 ring-violet-500/25' : 'border-white/10 bg-white/[0.02] hover:border-white/25 hover:bg-white/[0.04]'"
                            >
                                {{-- Mini preview of the style (shape, type, density); the accent follows the chosen color --}}
                                <span class="flex h-20 overflow-hidden border-b border-white/[0.06]" aria-hidden="true">
                                    @switch($key)
                                        @case('auto')
                                            <span class="flex flex-1 items-center justify-center bg-linear-to-br from-violet-200 via-sky-100 to-emerald-100">
                                                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/80 text-violet-600 shadow-sm">
                                                    <x-dash.icon name="sparkles" class="h-5 w-5" />
                                                </span>
                                            </span>
                                            @break
                                        @case('calm')
                                            <span class="flex flex-1 flex-col justify-center gap-2 bg-slate-50 px-4">
                                                <span class="h-2 w-16 rounded-md bg-slate-300"></span>
                                                <span class="h-1.5 w-full rounded-md bg-slate-200"></span>
                                                <span class="flex gap-1.5">
                                                    <span class="h-4 w-12 rounded-md" :style="accentStyle"></span>
                                                    <span class="h-4 w-10 rounded-md border border-slate-300 bg-white"></span>
                                                </span>
                                            </span>
                                            @break
                                        @case('warm')
                                            <span class="flex flex-1 items-center gap-3 bg-amber-50 px-4">
                                                <span class="h-10 w-10 shrink-0 rounded-full bg-orange-200"></span>
                                                <span class="flex min-w-0 flex-1 flex-col gap-1.5">
                                                    <span class="h-2 w-4/5 rounded-full bg-stone-300"></span>
                                                    <span class="h-5 w-14 rounded-full" :style="accentStyle"></span>
                                                </span>
                                            </span>
                                            @break
                                        @case('bold')
                                            <span class="theme-fixed flex flex-1 items-end justify-between gap-2 bg-zinc-900 px-4 pb-3">
                                                <span class="text-3xl font-extrabold leading-none tracking-tight text-white">87%</span>
                                                <span class="flex items-end gap-1">
                                                    <span class="h-3 w-2.5 rounded-sm bg-white/25"></span>
                                                    <span class="h-6 w-2.5 rounded-sm bg-white/40"></span>
                                                    <span class="h-10 w-2.5 rounded-sm" :style="accentStyle"></span>
                                                </span>
                                            </span>
                                            @break
                                        @case('elegant')
                                            <span class="flex flex-1 flex-col items-center justify-center gap-1.5 bg-stone-100 px-4">
                                                <span class="font-serif text-2xl italic leading-none text-stone-900">Aa</span>
                                                <span class="h-px w-10 bg-stone-400"></span>
                                                <span class="h-3.5 w-14 rounded-full" :style="accentStyle"></span>
                                            </span>
                                            @break
                                        @default
                                            <span class="flex flex-1 items-center bg-slate-100 px-3">
                                                <span class="flex w-full flex-col gap-1 rounded-sm border border-slate-300 bg-white p-1.5">
                                                    <span class="flex gap-1">
                                                        <span class="h-1.5 w-5 rounded-sm" :style="accentStyle"></span>
                                                        <span class="h-1.5 flex-1 rounded-sm bg-slate-300"></span>
                                                        <span class="h-1.5 w-4 rounded-sm bg-slate-300"></span>
                                                    </span>
                                                    <span class="flex gap-1">
                                                        <span class="h-1.5 w-5 rounded-sm bg-slate-200"></span>
                                                        <span class="h-1.5 flex-1 rounded-sm bg-slate-200"></span>
                                                        <span class="h-1.5 w-4 rounded-sm bg-slate-200"></span>
                                                    </span>
                                                    <span class="flex gap-1">
                                                        <span class="h-1.5 w-5 rounded-sm bg-slate-200"></span>
                                                        <span class="h-1.5 flex-1 rounded-sm bg-slate-200"></span>
                                                        <span class="h-1.5 w-4 rounded-sm bg-slate-200"></span>
                                                    </span>
                                                </span>
                                            </span>
                                    @endswitch
                                </span>
                                <span class="flex flex-1 flex-col gap-0.5 p-3">
                                    <span class="flex flex-wrap items-center gap-1.5 text-xs font-semibold text-white">
                                        {{ $style['label'] }}
                                        @if ($key === 'auto')
                                            <x-dash.badge variant="violet">Disarankan</x-dash.badge>
                                        @endif
                                    </span>
                                    <span class="text-[11px] leading-snug text-zinc-400">{{ $style['hint'] }}</span>
                                </span>
                                <span x-show="styleChoice === @js($key)" style="display: none;" class="absolute right-2 top-2 flex h-5 w-5 items-center justify-center rounded-full bg-violet-500 text-white shadow" aria-hidden="true">
                                    <x-dash.icon name="check" class="h-3 w-3" stroke="2.5" />
                                </span>
                            </button>
                        @endforeach
                    </div>
                </section>

                {{-- 3. Color --}}
                <section>
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h3 class="flex items-center gap-2 text-sm font-medium text-white">
                            <span class="flex h-5 w-5 items-center justify-center rounded-full bg-violet-500/20 text-[10px] font-semibold text-violet-200">3</span>
                            Warna utama
                        </h3>
                        <span class="text-xs text-zinc-400" x-text="colorChoice === 'auto' ? 'Dipilih AI sesuai PRD' : (@js($colorNames))[colorChoice]"></span>
                    </div>
                    <div role="radiogroup" aria-label="Warna utama" class="flex flex-wrap items-center gap-2.5">
                        <button
                            type="button"
                            role="radio"
                            x-on:click="colorChoice = 'auto'"
                            :aria-checked="colorChoice === 'auto'"
                            class="inline-flex h-9 items-center gap-2 rounded-full border px-3 text-xs font-medium transition"
                            :class="colorChoice === 'auto' ? 'border-violet-500/70 bg-violet-500/15 text-white ring-2 ring-violet-500/25' : 'border-white/10 bg-white/[0.03] text-zinc-300 hover:border-white/25'"
                        >
                            <span class="h-4 w-4 rounded-full bg-[conic-gradient(#8b5cf6,#0ea5e9,#10b981,#f59e0b,#f43f5e,#8b5cf6)]" aria-hidden="true"></span>
                            Otomatis
                        </button>
                        @foreach (config('ui_generation.colors') as $key => $hex)
                            <button
                                type="button"
                                role="radio"
                                x-on:click="colorChoice = @js($key)"
                                :aria-checked="colorChoice === @js($key)"
                                aria-label="{{ $colorNames[$key] ?? ucfirst($key) }}"
                                title="{{ $colorNames[$key] ?? ucfirst($key) }}"
                                class="flex h-9 w-9 items-center justify-center rounded-full text-white transition hover:scale-110"
                                :class="colorChoice === @js($key) ? 'ring-2 ring-white ring-offset-2 ring-offset-[#100f1b]' : ''"
                                style="background-color: {{ $hex }}"
                            >
                                <span x-show="colorChoice === @js($key)" style="display: none;" class="flex"><x-dash.icon name="check" class="h-4 w-4" stroke="2.5" /></span>
                            </button>
                        @endforeach
                    </div>
                </section>
            </div>

            <div class="flex shrink-0 flex-col-reverse gap-3 border-t border-white/5 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <span class="inline-flex items-center gap-1.5 text-xs text-zinc-400">
                    <img src="{{ asset('assets/icon-images/emerald-icon.png') }}" alt="" class="h-4 w-4 object-contain">
                    Biaya <strong class="font-medium text-emerald-300">{{ $uiCostLabel }}</strong>
                    <span class="text-zinc-600">·</span>
                    Saldo {{ number_format($tokenBalance, 0, ',', '.') }} token
                </span>
                <div class="flex gap-2">
                    <x-dash.button class="flex-1 sm:flex-none" x-on:click="designOpen = false">Batal</x-dash.button>
                    <x-dash.button variant="primary" icon="sparkles" class="flex-1 sm:flex-none" x-on:click="startUi()" x-bind:disabled="busy">{{ $screens->isEmpty() ? 'Buat tampilan' : 'Buat ulang' }}</x-dash.button>
                </div>
            </div>
        </div>
    </div>

    {{-- EDIT TITLE & DESCRIPTION --}}
    <div x-show="editInfoModalOpen" x-transition.opacity style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm">
        <div class="absolute inset-0" x-on:click="editInfoModalOpen = false" aria-hidden="true"></div>
        <div x-trap="editInfoModalOpen" role="dialog" aria-modal="true" aria-labelledby="info-modal-title" class="relative flex max-h-[calc(100dvh_-_2rem)] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
            <form x-on:submit.prevent="saveInfo()" class="m-0 flex min-h-0 flex-1 flex-col">
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-white/5 px-6 py-4">
                    <div class="min-w-0">
                        <h2 id="info-modal-title" class="lp-heading-font text-lg font-medium text-white">Ubah judul &amp; deskripsi</h2>
                        <p class="mt-0.5 text-xs text-zinc-400">Gratis, tanpa token. Perubahan langsung tersimpan ke proyek.</p>
                    </div>
                </div>

                <div class="custom-scrollbar min-h-0 flex-1 space-y-4 overflow-y-auto p-6">
                    <div>
                        <label for="edit-title-input" class="mb-1.5 block text-xs font-medium text-zinc-300">Judul proyek</label>
                        <input id="edit-title-input" type="text" x-model="$wire.editTitleInput" maxlength="255" autocomplete="off" autofocus placeholder="Misalnya: Aplikasi Kasir UMKM" class="{{ $inputClass }}">
                    </div>
                    <div>
                        <div class="mb-1.5 flex items-baseline justify-between gap-2">
                            <label for="edit-desc-input" class="block text-xs font-medium text-zinc-300">Deskripsi singkat</label>
                            <span class="text-[11px] tabular-nums text-zinc-600" aria-hidden="true" x-text="($wire.editDescInput || '').length + '/1000'"></span>
                        </div>
                        <textarea id="edit-desc-input" x-model="$wire.editDescInput" rows="4" maxlength="1000" placeholder="Jelaskan proyekmu dalam 1–2 kalimat." class="{{ $inputClass }} custom-scrollbar resize-none leading-relaxed"></textarea>
                    </div>
                </div>

                <div class="flex shrink-0 justify-end gap-2 border-t border-white/5 px-6 py-4">
                    <x-dash.button x-on:click="editInfoModalOpen = false">Batal</x-dash.button>
                    <x-dash.button type="submit" variant="primary" x-bind:disabled="!$wire.editTitleInput || $wire.editTitleInput.trim().length === 0 || !$wire.editDescInput || $wire.editDescInput.trim().length === 0">Simpan</x-dash.button>
                </div>
            </form>
        </div>
    </div>

    {{-- NOT ENOUGH TOKENS --}}
    <div x-show="insufficientOpen" x-transition.opacity style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm">
        <div class="absolute inset-0" x-on:click="insufficientOpen = false" aria-hidden="true"></div>
        <div x-trap="insufficientOpen" role="alertdialog" aria-modal="true" aria-labelledby="tokens-modal-title" aria-describedby="tokens-modal-desc" class="relative flex max-h-[calc(100dvh_-_2rem)] w-full max-w-md flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
            <div class="custom-scrollbar flex min-h-0 items-start gap-4 overflow-y-auto p-6">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-emerald-500/20 bg-emerald-500/10">
                    <img src="{{ asset('assets/icon-images/emerald-icon.png') }}" alt="" class="h-5 w-5 object-contain">
                </span>
                <div class="min-w-0">
                    <h2 id="tokens-modal-title" class="lp-heading-font text-lg font-medium text-white">Token kamu belum cukup</h2>
                    <p id="tokens-modal-desc" class="mt-1.5 text-sm leading-relaxed text-zinc-400">
                        <span x-text="insufficientText"></span>
                        Saldo workspace kamu sekarang <strong class="font-medium text-emerald-300">{{ number_format($tokenBalance, 0, ',', '.') }} token</strong>.
                    </p>
                </div>
            </div>
            <div class="flex shrink-0 justify-end gap-2 border-t border-white/5 px-6 py-4">
                <x-dash.button x-on:click="insufficientOpen = false">Nanti saja</x-dash.button>
                <x-dash.button variant="primary" icon="gem" href="/dashboard/pricing" wire:navigate>Top up token</x-dash.button>
            </div>
        </div>
    </div>

    {{-- SOMETHING FAILED --}}
    <div x-show="showErrorModal" x-transition.opacity style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm">
        <div class="absolute inset-0" x-on:click="showErrorModal = false" aria-hidden="true"></div>
        <div x-trap="showErrorModal" role="alertdialog" aria-modal="true" aria-labelledby="error-modal-title" aria-describedby="error-modal-desc" class="relative flex max-h-[calc(100dvh_-_2rem)] w-full max-w-md flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
            <div class="custom-scrollbar flex min-h-0 items-start gap-4 overflow-y-auto p-6">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-red-500/20 bg-red-500/10 text-red-300">
                    <x-dash.icon name="alert" class="h-5 w-5" />
                </span>
                <div class="min-w-0">
                    <h2 id="error-modal-title" class="lp-heading-font text-lg font-medium text-white">Belum berhasil</h2>
                    <p id="error-modal-desc" class="mt-1.5 break-words text-sm leading-relaxed text-zinc-400" x-text="errorMessage">Ada yang belum berhasil. Coba lagi ya.</p>
                </div>
            </div>
            <div class="flex shrink-0 justify-end gap-2 border-t border-white/5 px-6 py-4">
                <x-dash.button x-on:click="showErrorModal = false">Tutup</x-dash.button>
            </div>
        </div>
    </div>

    {{-- DELETE PROJECT --}}
    <div x-show="deleteModalOpen" x-transition.opacity style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm">
        <div class="absolute inset-0" x-on:click="deleteModalOpen = false" aria-hidden="true"></div>
        <div x-trap="deleteModalOpen" role="alertdialog" aria-modal="true" aria-labelledby="delete-modal-title" aria-describedby="delete-modal-desc" class="relative flex max-h-[calc(100dvh_-_2rem)] w-full max-w-md flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl">
            <div class="custom-scrollbar flex min-h-0 items-start gap-4 overflow-y-auto p-6">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-red-500/20 bg-red-500/10 text-red-300">
                    <x-dash.icon name="trash" class="h-5 w-5" />
                </span>
                <div class="min-w-0">
                    <h2 id="delete-modal-title" class="lp-heading-font text-lg font-medium text-white">Hapus proyek ini?</h2>
                    <p id="delete-modal-desc" class="mt-1.5 text-sm leading-relaxed text-zinc-400">
                        Proyek <strong class="break-words font-medium text-white" x-text="projectTitle">{{ $project->title }}</strong> beserta PRD, tampilan, chat, tech stack, roadmap, skema database, dan estimasi biayanya akan dihapus permanen. Tindakan ini tidak bisa dibatalkan.
                    </p>
                </div>
            </div>
            <div class="flex shrink-0 justify-end gap-2 border-t border-white/5 px-6 py-4">
                <x-dash.button x-on:click="deleteModalOpen = false" wire:loading.attr="disabled" wire:target="deleteProject">Batal</x-dash.button>
                <x-dash.button variant="danger" icon="trash" x-on:click="$wire.deleteProject()" wire:loading.attr="disabled" wire:target="deleteProject">
                    <span wire:loading.remove wire:target="deleteProject">Ya, hapus proyek</span>
                    <span wire:loading wire:target="deleteProject">Menghapus…</span>
                </x-dash.button>
            </div>
        </div>
    </div>

    {{-- Toast (the live region stays in the DOM so screen readers announce it) --}}
    <div role="status" class="pointer-events-none fixed inset-x-4 top-4 z-60 flex justify-center">
        <div x-show="toastOpen" x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="-translate-y-3 opacity-0" x-transition:enter-end="translate-y-0 opacity-100" x-transition:leave="transition duration-150 ease-in" x-transition:leave-end="opacity-0" style="display: none;" class="pointer-events-auto flex items-center gap-2.5 rounded-xl border border-emerald-500/30 bg-[#100f1b]/95 px-4 py-3 text-sm font-medium text-zinc-100 shadow-2xl shadow-black/50 backdrop-blur">
            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-300">
                <x-dash.icon name="check" class="h-3.5 w-3.5" />
            </span>
            <span x-text="toastMessage"></span>
        </div>
    </div>
</div>
