<?php

namespace App\Livewire;

use App\Models\DbColumn;
use App\Models\DbSchema;
use App\Models\Project;
use App\Models\ProjectCost;
use App\Models\Roadmap;
use App\Models\TechStack;
use App\Models\Workspace;
use App\Services\AIService;
use App\Services\ProjectStudio;
use App\Services\UiDesignSystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Project Studio: chat with the AI on the left, the generated result (PRD, UI prototype,
 * tech stack, roadmap, database, costs) on the right.
 */
class ProjectDetail extends Component
{
    public Project $project;

    // Edit info form
    public string $editTitleInput = '';
    public string $editDescInput = '';

    public function mount(Project $project)
    {
        $this->project = $project;
        $this->authorizeProject();

        $this->editTitleInput = $project->title;
        $this->editDescInput = (string) $project->description;

        // Projects created before the studio existed start with a summary + UI offer
        if (! $project->messages()->exists()) {
            ProjectStudio::seedConversation($project);
        }
    }

    /**
     * Every action works on the project of a workspace the user belongs to.
     */
    protected function authorizeProject(): void
    {
        abort_unless(
            auth()->check() && auth()->user()->workspaces()->whereKey($this->project->workspace_id)->exists(),
            403,
            'Anda tidak memiliki akses ke proyek ini.'
        );
    }

    protected function workspace(): ?Workspace
    {
        return Workspace::find($this->project->workspace_id);
    }

    protected function insufficient(int $needed): array
    {
        return [
            'error' => "Token tidak cukup. Dibutuhkan {$needed} token.",
            'insufficient' => true,
        ];
    }

    /**
     * Save the title and description updates to the database.
     */
    public function saveInfo()
    {
        $this->authorizeProject();

        $this->validate([
            'editTitleInput' => 'required|string|max:255',
            'editDescInput' => 'required|string|max:1000',
        ]);

        $this->project->update([
            'title' => $this->editTitleInput,
            'description' => $this->editDescInput,
        ]);

        $this->dispatch('info-saved', [
            'title' => $this->editTitleInput,
            'description' => $this->editDescInput,
        ]);

        $this->dispatch('refresh-sidebar');
    }

    // ------------------------------------------------------------------
    // Chat: change the project with AI
    // ------------------------------------------------------------------

    /**
     * Chat message from the user. The AI rewrites the project spec to include the change.
     */
    public function sendMessage(string $text): array
    {
        $this->authorizeProject();

        $text = trim($text);
        if (mb_strlen($text) < 3) {
            return ['error' => 'Tulis permintaanmu minimal 3 huruf ya.'];
        }
        if (mb_strlen($text) > 1000) {
            return ['error' => 'Pesan terlalu panjang. Maksimal 1000 karakter.'];
        }

        $user = auth()->user();
        $workspace = $this->workspace();
        if (! $workspace) {
            return ['error' => 'Workspace proyek ini tidak ditemukan.'];
        }

        $cost = ProjectStudio::EDIT_COST;
        if (! ProjectStudio::charge($workspace, $cost, 'modification', "Mengubah Proyek: {$this->project->title} (-{$cost} Token)", $user->id)) {
            return $this->insufficient($cost);
        }

        $this->project->messages()->create([
            'user_id' => $user->id,
            'role' => 'user',
            'content' => $text,
        ]);

        $result = $this->applyChange($text);

        if (isset($result['error'])) {
            ProjectStudio::refund($workspace, $cost, "Token dikembalikan: perubahan {$this->project->title} gagal", $user->id);

            $this->project->messages()->create([
                'role' => 'assistant',
                'content' => "Maaf, perubahannya belum berhasil. {$cost} token kamu sudah dikembalikan. Coba kirim lagi ya.",
                'meta' => ['type' => 'error'],
            ]);

            // The chat already explains what happened
            return ['error' => $result['error'], 'replied' => true];
        }

        $reply = $result['summary'] ?: 'Sudah aku perbarui. Cek hasilnya ya.';
        if ($this->project->screens()->exists()) {
            $reply .= "\n\nCatatan: tampilan (prototype) masih dari versi sebelumnya. Klik \"Buat ulang\" di tab Tampilan kalau ingin ikut diperbarui.";
        }

        $this->project->messages()->create([
            'role' => 'assistant',
            'content' => $reply,
            'meta' => ['type' => 'change'],
        ]);

        $this->dispatch('refresh-sidebar');

        return [
            'success' => true,
            'title' => $this->project->title,
            'description' => $this->project->description,
        ];
    }

    /**
     * Ask the AI for the updated spec and replace the project data with it.
     *
     * @return array ['summary' => string] | ['error' => string]
     */
    protected function applyChange(string $requestText): array
    {
        @set_time_limit(180);

        $this->project->loadMissing(['techStacks', 'roadmaps', 'dbSchemas.columns', 'costs']);

        // 1. Gather current state of the project
        $currentState = "PROYEK SEBELUMNYA:\n";
        $currentState .= "- Judul: " . $this->project->title . "\n";
        $currentState .= "- Deskripsi: " . $this->project->description . "\n";
        $currentState .= "- PRD: \n" . $this->project->prd_markdown . "\n\n";

        $currentState .= "TECH STACK SEBELUMNYA:\n";
        foreach ($this->project->techStacks as $tech) {
            $currentState .= "- Layer: {$tech->layer}, Nama: {$tech->name}, Deskripsi: {$tech->description}\n";
        }

        $currentState .= "\nROADMAP SEBELUMNYA:\n";
        foreach ($this->project->roadmaps as $step) {
            $currentState .= "- Waktu: {$step->time}, Judul: {$step->title}, Deskripsi: {$step->description}\n";
        }

        $currentState .= "\nDATABASE SCHEMA SEBELUMNYA:\n";
        foreach ($this->project->dbSchemas as $schema) {
            $currentState .= "- Tabel: {$schema->table_name} ({$schema->table_desc})\n";
            foreach ($schema->columns as $col) {
                $currentState .= "  * Kolom: {$col->name}, Tipe: {$col->type}, Nullable: {$col->nullable}, Deskripsi: {$col->desc}\n";
            }
        }

        // 2. Detect vague or unclear change request
        $requestTrimmed = trim($requestText);
        $inputGuard = "";
        if (mb_strlen($requestTrimmed) < 10) {
            $inputGuard = "PERINGATAN INPUT: Permintaan perubahan pengguna sangat singkat (\"{$requestTrimmed}\"). Interpretasikan secara cerdas berdasarkan konteks proyek yang ada — jika permintaan ambigu, lakukan perbaikan/optimasi umum pada arsitektur, database schema, dan roadmap proyek yang sudah ada. Jangan pernah menghasilkan output kosong.\n\n";
        }

        // 3. Build prompt — Professional IT Project Manager (Update Mode)
        $prompt = "PERAN: Kamu adalah seorang IT Project Manager profesional berpengalaman 10+ tahun yang sedang melakukan iterasi perubahan pada proyek software existing. Kamu memiliki keahlian mendalam dalam arsitektur sistem, perencanaan teknis, estimasi biaya infrastruktur, dan perancangan database relasional.

INSTRUKSI INTI:
- Hasilkan versi TERBARU dari seluruh spesifikasi proyek berdasarkan permintaan perubahan pengguna.
- Bahasa output WAJIB Bahasa Indonesia, namun istilah teknis tetap dalam bahasa Inggris.
- JANGAN bertele-tele. Langsung ke inti. Target output maksimal 2500 token.
- Output HARUS berupa raw JSON valid tanpa pembungkus markdown.
- Pertahankan elemen yang tidak diminta untuk diubah, namun sesuaikan jika ada dampak domino dari perubahan yang diminta.

{$inputGuard}PERMINTAAN PERUBAHAN DARI PENGGUNA:
\"{$requestTrimmed}\"

{$currentState}

ATURAN KUALITAS PEMBARUAN:
1. PRD (`prd_markdown`) harus diperbarui untuk mencerminkan perubahan yang diminta — tambahkan, ubah, atau hapus fitur/modul sesuai instruksi. Pertahankan format PRD profesional: ringkasan eksekutif, tabel masalah vs solusi, definisi peran, daftar fitur per modul, alur bisnis, integrasi AI jika relevan, dan non-functional requirements.
2. Database schema (`db_schemas`) WAJIB 100% konsisten dengan PRD yang sudah diperbarui. Jika ada fitur baru, tambahkan tabel/kolom yang relevan. Jika ada fitur yang dihapus, hapus tabel terkait. Sertakan id (PK), foreign keys, timestamps, dan soft-delete jika sesuai.
3. Roadmap (`roadmaps`) harus diperbarui menjadi checklist pemrograman konkret bertahap — BUKAN fase generik. Setiap langkah harus menyebutkan file, migration, controller/model, atau command yang spesifik. Gunakan estimasi waktu 'Hari X-Y'.
4. Tech stack (`tech_stacks`) harus disesuaikan jika perubahan memerlukan teknologi baru atau penggantian teknologi. Minimal 4 layer.
5. Biaya (`costs`) harus realistis untuk pasar Indonesia. `first_deployment_cost` = total one_time + 1 bulan recurring.
6. `change_summary` berisi 1-3 kalimat santai dan mudah dipahami (Bahasa Indonesia, sapa pengguna dengan \"kamu\") tentang apa saja yang kamu ubah.

STRUKTUR JSON YANG HARUS DIKEMBALIKAN:
{
  \"change_summary\": \"Sudah aku tambahkan fitur ... Tabel ... juga ikut diperbarui.\",
  \"title\": \"Nama proyek yang diperbarui\",
  \"description\": \"Deskripsi singkat 1-2 kalimat yang diperbarui (Bahasa Indonesia).\",
  \"prd_markdown\": \"# PRD — [Judul Proyek]\\n\\n## 1. Ringkasan Eksekutif\\n...\\n\\n## 2. Masalah & Solusi\\n| # | Masalah | Solusi |\\n|---|---------|-------|\\n| 1 | ... | ... |\\n\\n## 3. Target Pengguna & Peran\\n...\\n\\n## 4. Fitur Utama per Modul\\n...\\n\\n## 5. Alur Bisnis Utama\\n...\\n\\n## 6. Integrasi AI (Jika Ada)\\n...\\n\\n## 7. Non-Functional Requirements\\n...\",
  \"first_deployment_cost\": 0,
  \"tech_stacks\": [
    {
      \"layer\": \"Frontend\",
      \"name\": \"React.js\",
      \"icon\": \"🌐\",
      \"description\": \"Penjelasan singkat (Bahasa Indonesia).\"
    }
  ],
  \"roadmaps\": [
    {
      \"title\": \"Judul langkah konkret\",
      \"time\": \"Hari 1-2\",
      \"icon\": \"⚙️\",
      \"description\": \"Instruksi spesifik dan teknis (Bahasa Indonesia).\"
    }
  ],
  \"db_schemas\": [
    {
      \"table_name\": \"users\",
      \"table_desc\": \"Penjelasan singkat (Bahasa Indonesia)\",
      \"columns\": [
        {
          \"name\": \"id\",
          \"type\": \"BigInt (PK, Auto Increment)\",
          \"nullable\": \"No\",
          \"desc\": \"Penjelasan singkat (Bahasa Indonesia)\"
        }
      ]
    }
  ],
  \"costs\": [
    {
      \"type\": \"one_time\",
      \"name\": \"Domain .com\",
      \"price\": 150000
    },
    {
      \"type\": \"recurring\",
      \"name\": \"VPS Hosting / bulan\",
      \"price\": 50000
    }
  ]
}";

        try {
            $aiResult = AIService::call($prompt);
            if (isset($aiResult['error'])) {
                return ['error' => $aiResult['error']];
            }
            $data = $aiResult['data'];

            DB::transaction(function () use ($data) {
                $this->project->update([
                    'title' => $data['title'],
                    'description' => $data['description'] ?? $this->project->description,
                    'prd_markdown' => $data['prd_markdown'] ?? $this->project->prd_markdown,
                    'first_deployment_cost' => $data['first_deployment_cost'] ?? 0,
                ]);

                // Replace old relationships
                $this->project->techStacks()->delete();
                $this->project->roadmaps()->delete();
                $this->project->dbSchemas()->delete();
                $this->project->costs()->delete();

                foreach (($data['tech_stacks'] ?? []) as $tech) {
                    TechStack::create([
                        'project_id' => $this->project->id,
                        'layer' => $tech['layer'] ?? '',
                        'name' => $tech['name'] ?? '',
                        'icon' => $tech['icon'] ?? '⚙️',
                        'description' => $tech['description'] ?? '',
                    ]);
                }

                foreach (($data['roadmaps'] ?? []) as $step) {
                    Roadmap::create([
                        'project_id' => $this->project->id,
                        'title' => $step['title'] ?? '',
                        'time' => $step['time'] ?? '',
                        'icon' => $step['icon'] ?? '📋',
                        'description' => $step['description'] ?? '',
                    ]);
                }

                foreach (($data['db_schemas'] ?? []) as $table) {
                    $schema = DbSchema::create([
                        'project_id' => $this->project->id,
                        'table_name' => $table['table_name'] ?? '',
                        'table_desc' => $table['table_desc'] ?? '',
                    ]);

                    foreach (($table['columns'] ?? []) as $col) {
                        DbColumn::create([
                            'db_schema_id' => $schema->id,
                            'name' => $col['name'] ?? '',
                            'type' => $col['type'] ?? '',
                            'nullable' => $col['nullable'] ?? 'No',
                            'desc' => $col['desc'] ?? '',
                        ]);
                    }
                }

                foreach (($data['costs'] ?? []) as $item) {
                    ProjectCost::create([
                        'project_id' => $this->project->id,
                        'type' => $item['type'] ?? 'one_time',
                        'name' => $item['name'] ?? '',
                        'price' => $item['price'] ?? 0,
                    ]);
                }
            });

            // Reload relationships to refresh the result panel
            $this->project->load(['techStacks', 'roadmaps', 'dbSchemas.columns', 'costs']);
            $this->editTitleInput = $this->project->title;
            $this->editDescInput = (string) $this->project->description;

            return ['summary' => Str::limit(trim((string) ($data['change_summary'] ?? '')), 600)];
        } catch (\Throwable $e) {
            Log::error('Error updating project via AI: ' . $e->getMessage());

            return ['error' => 'Terjadi kesalahan saat menyimpan perubahan. Coba lagi ya.'];
        }
    }

    // ------------------------------------------------------------------
    // UI prototype
    // ------------------------------------------------------------------

    /**
     * Start a UI prototype: plan the screens, then the browser builds them one by one
     * with generateScreen(). The first generation of a project is free.
     * $style and $color are the user's picks from config/ui_generation.php ("auto" = AI decides).
     */
    public function startUi(string $platform, string $style = 'auto', string $color = 'auto'): array
    {
        $this->authorizeProject();

        if (! in_array($platform, ['web', 'mobile'], true)) {
            return ['error' => 'Pilih Web atau Mobile.'];
        }

        $user = auth()->user();
        $workspace = $this->workspace();
        if (! $workspace) {
            return ['error' => 'Workspace proyek ini tidak ditemukan.'];
        }

        $label = ProjectStudio::platformLabel($platform);
        $cost = ProjectStudio::uiCost($this->project);
        if (! ProjectStudio::charge($workspace, $cost, 'ui_generation', "Generate tampilan {$label}: {$this->project->title} (-{$cost} Token)", $user->id)) {
            return $this->insufficient($cost);
        }

        @set_time_limit(150);
        $this->project->loadMissing(['techStacks', 'dbSchemas']);

        $preferences = UiDesignSystem::preferences($style, $color);
        $plan = ProjectStudio::planScreens($this->project, $platform, $preferences);
        if (isset($plan['error'])) {
            ProjectStudio::refund($workspace, $cost, "Token dikembalikan: generate tampilan {$this->project->title} gagal", $user->id);

            return ['error' => $plan['error']];
        }

        DB::transaction(function () use ($plan, $platform) {
            $this->project->screens()->delete();

            foreach ($plan['screens'] as $index => $screen) {
                $this->project->screens()->create($screen + [
                    'sort_order' => $index,
                    'status' => 'pending',
                ]);
            }

            $this->project->update([
                'ui_platform' => $platform,
                'ui_theme' => $plan['theme'],
                'ui_style' => $plan['style'],
                'ui_generation_count' => (int) $this->project->ui_generation_count + 1,
            ]);
        });

        $this->closeUiOffers();

        $names = collect($plan['screens'])->pluck('name')->implode(', ');
        $this->project->messages()->create([
            'user_id' => $user->id,
            'role' => 'user',
            'content' => "Buatkan tampilan versi {$label}"
                . ($preferences['style'] !== 'auto' ? ', gaya ' . config("ui_generation.styles.{$preferences['style']}.label") : '')
                . ($preferences['color'] !== 'auto' ? ', warna ' . $preferences['color'] : '') . '.',
        ]);
        $this->project->messages()->create([
            'role' => 'assistant',
            'content' => 'Siap! Aku buatkan ' . count($plan['screens']) . " layar: {$names}. "
                . 'Tiap layar butuh sekitar 1 menit. Hasilnya muncul satu per satu di tab Tampilan.',
            'meta' => ['type' => 'ui_plan'],
        ]);

        return [
            'success' => true,
            'charged' => $cost,
            'screen_ids' => $this->project->screens()->pluck('id')->all(),
        ];
    }

    /**
     * Build the code of one screen. Failed screens can be retried without extra tokens.
     */
    public function generateScreen(int $id): array
    {
        $this->authorizeProject();

        $screen = $this->project->screens()->whereKey($id)->first();
        if (! $screen) {
            return ['error' => 'Layar tidak ditemukan.'];
        }
        if ($screen->status === 'ready') {
            return ['success' => true];
        }

        @set_time_limit(420); // up to two AI attempts of 180 seconds
        $this->project->load(['dbSchemas.columns', 'screens']);

        $result = ProjectStudio::buildScreen($this->project, $screen);

        if (isset($result['error'])) {
            $screen->update(['status' => 'failed', 'error' => Str::limit($result['error'], 490)]);
        } else {
            $screen->update(['status' => 'ready', 'code' => $result['code'], 'error' => null]);
        }

        $this->announceUiDone();

        return isset($result['error']) ? ['error' => $result['error']] : ['success' => true];
    }

    /**
     * "Nanti saja" on the UI offer in the chat.
     */
    public function dismissUiOffer(): void
    {
        $this->authorizeProject();

        if ($this->closeUiOffers() === 0) {
            return;
        }

        $this->project->messages()->create([
            'role' => 'assistant',
            'content' => 'Oke! Kalau nanti mau dibuatkan tampilannya, buka tab Tampilan.',
            'meta' => ['type' => 'info'],
        ]);
    }

    /**
     * Mark open UI offers as answered so their buttons disappear. Returns how many were open.
     */
    protected function closeUiOffers(): int
    {
        $closed = 0;

        foreach ($this->project->messages()->where('role', 'assistant')->get() as $message) {
            if ($message->type() === 'ui_offer' && empty($message->meta['answered'])) {
                $message->update(['meta' => array_merge($message->meta ?? [], ['answered' => true])]);
                $closed++;
            }
        }

        return $closed;
    }

    /**
     * Post one "done" message when the last pending screen of a generation is finished.
     */
    protected function announceUiDone(): void
    {
        $screens = $this->project->screens()->get(['id', 'status']);
        if ($screens->isEmpty() || $screens->contains('status', 'pending')) {
            return;
        }

        $lastUi = $this->project->messages()->where('role', 'assistant')->get()
            ->last(fn ($message) => in_array($message->type(), ['ui_plan', 'ui_done'], true));
        if (! $lastUi || $lastUi->type() !== 'ui_plan') {
            return;
        }

        $ready = $screens->where('status', 'ready')->count();
        $failed = $screens->where('status', 'failed')->count();

        $content = $ready > 0
            ? "Tampilan selesai! {$ready} layar siap dicoba. Klik tombol di dalam prototype untuk pindah layar, lalu pakai \"Salin kode\" untuk mengambil kodenya."
            : 'Maaf, tampilannya belum berhasil dibuat.';
        if ($failed > 0) {
            $content .= " {$failed} layar gagal dibuat, klik \"Coba lagi\" di layar tersebut (gratis).";
        }

        $this->project->messages()->create([
            'role' => 'assistant',
            'content' => $content,
            'meta' => ['type' => 'ui_done'],
        ]);
    }

    /**
     * Delete the current project from the database.
     */
    public function deleteProject()
    {
        $this->authorizeProject();

        $projectTitle = $this->project->title;

        // Related rows are cascade-deleted by the database
        $this->project->delete();

        $this->dispatch('refresh-sidebar');

        session()->flash('success', "Proyek '{$projectTitle}' berhasil dihapus.");

        return redirect()->route('dashboard.home');
    }

    public function render()
    {
        $this->project->loadMissing(['techStacks', 'roadmaps', 'dbSchemas.columns', 'costs']);

        return view('livewire.project-detail', [
            'messages' => $this->project->messages()->get(),
            'screens' => $this->project->screens()->get(),
            'uiCost' => ProjectStudio::uiCost($this->project),
            'editCost' => ProjectStudio::EDIT_COST,
            'recommendedPlatform' => ProjectStudio::recommendedPlatform($this->project),
            // Last style/color picked in the "Atur tampilan" dialog, shown again on "Buat ulang"
            'lastChoice' => UiDesignSystem::preferences($this->project->ui_style['choice']['style'] ?? null, $this->project->ui_style['choice']['color'] ?? null),
            'tokenBalance' => (int) Workspace::whereKey($this->project->workspace_id)->value('tokens_balance'),
        ]);
    }
}
