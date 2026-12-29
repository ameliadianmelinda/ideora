<?php

namespace App\Livewire;

use App\Models\DbColumn;
use App\Models\DbSchema;
use App\Models\Project;
use App\Models\ProjectCost;
use App\Models\TechStack;
use App\Models\Workspace;
use App\Services\AIService;
use App\Services\ProjectSpecPrompt;
use App\Services\ProjectStudio;
use App\Services\UiDesignSystem;
use App\Services\WorkPlan;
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
                'content' => "Maaf, perubahannya belum berhasil. {$cost} token kamu sudah dikembalikan. " . ProjectStudio::failureHint($result['error']),
                'meta' => ['type' => 'error'],
            ]);

            // The chat already explains what happened
            return ['error' => $result['error'], 'replied' => true];
        }

        $reply = $result['summary'] ?: 'Sudah aku perbarui. Cek hasilnya ya.';
        $changes = $result['ui']['screens'] ?? [];
        if ($changes !== []) {
            $names = $this->project->screens()->whereKey(array_keys($changes))->pluck('name')->implode(', ');
            $reply .= "\n\nSekarang aku perbarui layarnya: {$names}. Sekitar 1 menit per layar, lihat di tab Tampilan.";
        }

        $this->project->messages()->create([
            'role' => 'assistant',
            'content' => $reply,
            // "screens" (id => what to change) is what generateScreen() still has to apply
            'meta' => ['type' => 'change'] + ($changes !== [] ? ['request' => $text, 'screens' => $changes] : []),
        ]);

        $this->dispatch('refresh-sidebar');

        return [
            'success' => true,
            'title' => $this->project->title,
            'description' => $this->project->description,
            'ui_changed' => $result['ui']['changed'] ?? false,
            'screen_ids' => array_keys($changes),
        ];
    }

    /**
     * Ask the AI for the updated spec and replace the project data with it.
     *
     * @return array ['summary' => string, 'ui' => array] | ['error' => string]
     */
    protected function applyChange(string $requestText): array
    {
        try {
            $aiResult = $this->askForChange($requestText);
            if (isset($aiResult['error'])) {
                return ['error' => $aiResult['error']];
            }
            $data = $aiResult['data'];

            // New change ideas from the AI. Without them the old ones stay, minus the one just sent.
            $suggestions = ProjectStudio::cleanSuggestions($data['next_suggestions'] ?? null)
                ?: array_values(array_filter(
                    ProjectStudio::cleanSuggestions($this->project->chat_suggestions),
                    fn ($idea) => mb_strtolower($idea) !== mb_strtolower(rtrim(trim($requestText), '.!; ')),
                ));

            // Only the look changes: the PRD, database and work plan stay as they are
            if (($data['ui_only'] ?? false) === true) {
                $ui = DB::transaction(fn () => ProjectStudio::applyUiChange($this->project, $data, $requestText));
                if (! $ui['changed']) {
                    return ['error' => 'AI belum menemukan bagian tampilan yang perlu diubah. Coba tulis lebih jelas ya.'];
                }
                $this->project->update(['chat_suggestions' => $suggestions ?: null]);

                return ['summary' => Str::limit(trim((string) ($data['change_summary'] ?? '')), 600), 'ui' => $ui];
            }

            $ui = DB::transaction(function () use ($data, $suggestions, $requestText) {
                $this->project->update([
                    'title' => $data['title'],
                    'description' => $data['description'] ?? $this->project->description,
                    'prd_markdown' => $data['prd_markdown'] ?? $this->project->prd_markdown,
                    'first_deployment_cost' => $data['first_deployment_cost'] ?? $this->project->first_deployment_cost ?? 0,
                    'chat_suggestions' => $suggestions ?: null,
                ]);

                // Replace old relationships. A part missing from the answer (cut off by the AI) keeps its old content
                if (! empty($data['tech_stacks'])) {
                    $this->project->techStacks()->delete();
                }
                if (! empty($data['db_schemas'])) {
                    $this->project->dbSchemas()->delete();
                }
                if (! empty($data['costs'])) {
                    $this->project->costs()->delete();
                }

                foreach (($data['tech_stacks'] ?? []) as $tech) {
                    TechStack::create([
                        'project_id' => $this->project->id,
                        'layer' => $tech['layer'] ?? '',
                        'name' => $tech['name'] ?? '',
                        'icon' => $tech['icon'] ?? '⚙️',
                        'description' => $tech['description'] ?? '',
                    ]);
                }

                if (! empty($data['roadmaps'])) {
                    $this->project->roadmaps()->delete();
                    $this->project->milestones()->delete();
                    WorkPlan::save($this->project, $data);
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

                return ProjectStudio::applyUiChange($this->project, $data, $requestText);
            });

            // Reload relationships to refresh the result panel
            $this->project->load(['techStacks', 'milestones', 'roadmaps', 'dbSchemas.columns', 'costs']);
            $this->editTitleInput = $this->project->title;
            $this->editDescInput = (string) $this->project->description;

            return ['summary' => Str::limit(trim((string) ($data['change_summary'] ?? '')), 600), 'ui' => $ui];
        } catch (\Throwable $e) {
            Log::error('Error updating project via AI: ' . $e->getMessage());

            return ['error' => 'Terjadi kesalahan saat menyimpan perubahan. Coba lagi ya.'];
        }
    }

    /**
     * What the request changes: ['data' => array] | ['error' => string]. The quickest way that fits:
     * a plain colour/font/platform request needs no AI, a look request gets a short prompt, and the rest
     * gets the whole project (PRD, tech stack, work plan, database, screens) with the standards.
     */
    protected function askForChange(string $requestText): array
    {
        if ($this->project->screens()->exists()) {
            $plain = ProjectStudio::plainLookRequest($requestText, (string) $this->project->ui_platform);
            if ($plain) {
                return ['data' => $plain];
            }

            if (! preg_match('/\b(prd|tech\s*stack|roadmap|database|biaya)/i', $requestText)) {
                @set_time_limit(90);
                $look = AIService::complete(ProjectSpecPrompt::forLook($this->project, $requestText), true, 60);
                if (($look['data']['ui_only'] ?? false) === true) {
                    return $look;
                }
                if (isset($look['error']) && ProjectStudio::isBlocked($look['error'])) {
                    return $look;
                }
            }
        }

        $prompt = ProjectSpecPrompt::forChange($this->project, $requestText);

        return AIService::retry(fn () => AIService::call($prompt));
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

        $this->project->loadMissing(['techStacks', 'dbSchemas']);

        $preferences = UiDesignSystem::preferences($style, $color);
        $plan = ProjectStudio::planScreens($this->project, $platform, $preferences);
        if (isset($plan['error'])) {
            ProjectStudio::refund($workspace, $cost, "Token dikembalikan: generate tampilan {$this->project->title} gagal", $user->id);

            return ['error' => ProjectStudio::readableError($plan['error'])];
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

        @set_time_limit(420); // see the attempts in ProjectStudio::buildScreen
        $this->project->load(['dbSchemas.columns', 'screens']);

        // A change from the chat edits the screen; it stays open (and can be retried) until it worked
        $change = ProjectStudio::pendingChange($this->project, $screen);
        $result = ProjectStudio::buildScreen($this->project, $screen, $change);

        if (isset($result['error']) && ProjectStudio::isBlocked($result['error'])) {
            // The other screens would fail as well: the page stops here and all of them can be resumed
            $screen->update(['status' => 'pending', 'error' => null]);

            return ['error' => ProjectStudio::readableError($result['error']), 'blocked' => true];
        }
        if (isset($result['error'])) {
            Log::error("Screen \"{$screen->slug}\" failed: {$result['error']}");
            $screen->update(['status' => 'failed', 'error' => Str::limit(ProjectStudio::readableError($result['error']), 490)]);
        } else {
            $screen->update(['status' => 'ready', 'code' => $result['code'], 'error' => null]);
            ProjectStudio::closeChange($this->project, $screen);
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
            ->last(fn ($message) => in_array($message->type(), ['ui_plan', 'ui_done'], true) || isset($message->meta['screens']));
        // After "Coba lagi" the message about failed screens is brought up to date
        $done = $lastUi?->type() === 'ui_done' ? $lastUi : null;
        if (! $lastUi || ($done && empty($done->meta['failed']))) {
            return;
        }
        $isChange = $done ? ! empty($done->meta['change']) : $lastUi->type() === 'change';

        $ready = $screens->where('status', 'ready')->count();
        $failed = $screens->where('status', 'failed')->count();

        $content = $ready > 0
            ? "Tampilan selesai! {$ready} layar siap dicoba. Klik tombol di dalam prototype untuk pindah layar, lalu pakai \"Salin kode\" untuk mengambil kodenya."
            : 'Maaf, tampilannya belum berhasil dibuat.';
        if ($isChange) {
            $content = $failed > 0 ? 'Pembaruan tampilan selesai, tapi belum semuanya berhasil.' : 'Tampilannya sudah diperbarui. Cek di tab Tampilan ya.';
        }
        if ($failed > 0) {
            $content .= " {$failed} layar gagal " . ($isChange ? 'diperbarui' : 'dibuat') . ", klik \"Coba lagi\" di layar tersebut (gratis).";
        }

        $values = ['content' => $content, 'meta' => ['type' => 'ui_done', 'failed' => $failed, 'change' => $isChange]];
        $done ? $done->update($values) : $this->project->messages()->create(['role' => 'assistant'] + $values);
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
        $this->project->loadMissing(['techStacks', 'milestones', 'roadmaps', 'dbSchemas.columns', 'costs']);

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
