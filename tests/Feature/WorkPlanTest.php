<?php

namespace Tests\Feature;

use App\Livewire\CreateProject;
use App\Livewire\ProjectDetail;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ProjectSpecPrompt;
use App\Services\ProjectStudio;
use App\Services\UiDesignSystem;
use App\Services\WorkPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The project spec follows the PRD standards (29148, ISO 25010, MoSCoW, Diberikan/Ketika/Maka) and
 * the roadmap is an Odoo-style work plan: milestones, tasks with priority, hours, role, tags, FR IDs,
 * sub-tasks and "blocked by". Runs the real flow with a fake AI that returns a messy answer.
 */
class WorkPlanTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    protected array $prompts = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ai.provider' => 'openai',
            'services.ai.providers.openai' => ['key' => 'test-key', 'model' => 'test-model'],
        ]);

        Http::fake(function (Request $request) {
            $prompt = (string) ($request->data()['messages'][0]['content'] ?? '');
            $this->prompts[] = $prompt;
            $spec = str_contains($prompt, 'PERMINTAAN PERUBAHAN DARI PENGGUNA') ? self::changedSpec() : self::messySpec();

            return Http::response(['choices' => [['message' => ['content' => json_encode($spec)]]]]);
        });
    }

    public function test_a_new_project_gets_the_standard_prompt_and_a_cleaned_up_work_plan(): void
    {
        [$user, $project] = $this->createProject();

        // The prompt carries the standards, the 11 headings and the size limits
        $prompt = $this->prompts[0];
        foreach (['ISO/IEC/IEEE 29148', 'ISO/IEC 25010', 'MoSCoW', '"Sistem harus …"', 'Diberikan [kondisi awal], Ketika [aksi], Maka', '"milestones": 3-4 item', '"roadmaps": 6-10 task', '"blocked_by"', '"sub_tasks"', 'diakhiri ID FR terkait', 'target total 700-1000 kata'] as $rule) {
            $this->assertStringContainsString($rule, $prompt);
        }
        foreach (ProjectSpecPrompt::PRD_HEADINGS as $heading) {
            $this->assertStringContainsString('## ' . $heading, $prompt);
        }
        $this->assertStringContainsString('Aplikasi kasir untuk UMKM', $prompt);
        $this->assertStringNotContainsString('2500 token', $prompt);
        $this->assertStringNotContainsString('change_summary', $prompt);

        // Milestones become M1, M2 with a clean name and a day number
        $milestones = $project->milestones;
        $this->assertSame(['M1', 'M2'], $milestones->pluck('code')->all());
        $this->assertSame(['Fondasi', 'Laporan'], $milestones->pluck('name')->all());
        $this->assertSame([4, 12], $milestones->pluck('deadline_day')->all());

        // Tasks: the one without a title is skipped, the duplicate codes are renumbered
        $tasks = $project->roadmaps;
        $this->assertSame(['T-01', 'T-02', 'T-03'], $tasks->pluck('code')->all());
        $this->assertSame(['M1', 'M1', 'M2'], $tasks->map(fn ($task) => $task->milestone?->code)->all());
        $this->assertSame([1, 1, 0], $tasks->pluck('priority')->all());
        $this->assertSame([6.0, 7.0, 6.0], $tasks->pluck('allocated_hours')->all());
        $this->assertSame(['setup', 'database', 'a', 'b', 'c'], $tasks[0]->tags);
        $this->assertSame(['FR-01', 'NFR-02'], $tasks[0]->requirement_refs);
        $this->assertSame(['Inisialisasi repo Laravel', 'Atur koneksi database di .env'], $tasks[0]->sub_tasks);
        $this->assertSame('📋', $tasks[0]->icon);
        $this->assertSame('Full-stack Developer', $tasks[0]->assignee_role);
        // Its own code and an unknown code are dropped; "T-1" of the second task points at the first T-01
        $this->assertNull($tasks[0]->blocked_by);
        $this->assertSame(['T-01'], $tasks[1]->blocked_by);
        // "T-01" twice counts once and its own old code (T-04, now T-03) is dropped
        $this->assertSame(['T-01'], $tasks[2]->blocked_by);

        // The chat summary counts tasks and milestones
        $this->assertStringContainsString('3 task roadmap dalam 2 milestone', $project->messages()->where('meta->type', 'summary')->value('content'));
    }

    public function test_the_roadmap_tab_and_the_export_show_the_work_plan(): void
    {
        [$user, $project] = $this->createProject();

        Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project])
            // Summary, milestone header and task card
            ->assertSee('Hari kerja')
            ->assertSee('±12')
            ->assertSee('Prioritas tinggi')
            ->assertSee('Target hari ke-4')
            ->assertSee('Selesai saat:')
            ->assertSee('2 task · 13 jam')
            ->assertSee('Prioritas tinggi:')
            ->assertSee('Memenuhi FR-01, NFR-02')
            ->assertSee('#database')
            ->assertSee('Diblokir oleh T-01')
            ->assertSee('Memblokir T-02, T-03')
            ->assertSee('Inisialisasi repo Laravel')
            ->assertDontSee('Task lainnya')
            // PRD tables scroll on phones and ID cells do not wrap
            ->assertSeeHtml('<div class="lp-prose-table"><table>')
            ->assertSeeHtml('<td class="lp-prose-id">FR-01</td>')
            // "Ekspor ke AI" file (English)
            ->assertSee('Milestones: 2 · Tasks: 3 · Estimate: 19 h · Duration: ~12 working days')
            ->assertSee('### M1 · Fondasi (target: day 4)')
            ->assertSee('Done when: Kasir bisa masuk dan mencatat transaksi.')
            ->assertSee('#### T-01 ★ Setup proyek & database (Hari 1-2)')
            ->assertSee('Estimate: 6 h · Role: Full-stack Developer · Tags: setup, database, a, b, c')
            ->assertSee('Fulfils: FR-01, NFR-02')
            ->assertSee('Blocks: T-02, T-03')
            ->assertSee('Blocked by: T-01')
            ->assertSee('- [ ] Inisialisasi repo Laravel');
    }

    public function test_an_older_roadmap_stays_a_numbered_list(): void
    {
        $user = $this->newUserWithWorkspace();
        $project = Project::create([
            'user_id' => $user->id,
            'workspace_id' => $user->current_workspace_id,
            'title' => 'Proyek Lama',
            'slug' => 'proyek-lama-' . Str::random(4),
            'description' => 'Dibuat sebelum ada milestone.',
            'prd_markdown' => "# PRD\n\n## Fitur\n- Satu",
        ]);
        foreach ([['Setup', 'Hari 1'], ['Fitur inti', 'Hari 2-3']] as [$title, $time]) {
            Roadmap::create(['project_id' => $project->id, 'title' => $title, 'time' => $time, 'icon' => '⚙️', 'description' => "Kerjakan {$title}."]);
        }
        $project->load(['techStacks', 'milestones', 'roadmaps', 'dbSchemas']);

        $this->assertStringContainsString('2 langkah roadmap', ProjectStudio::summary($project));
        $this->assertFalse(WorkPlan::overview($project->milestones, $project->roadmaps)['detailed']);

        Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project])
            ->assertSee('Fitur inti')
            ->assertSeeHtml('border-violet-500/40 bg-violet-500/15 text-violet-200">1</span>')
            ->assertSeeHtml('text-zinc-400">2</span>')
            ->assertDontSee('Hari kerja')
            ->assertDontSee('Task lainnya')
            ->assertSee('### Step 1: Setup (Hari 1)')
            ->assertSee('### Step 2: Fitur inti (Hari 2-3)');

        $this->get('/shared/project/' . $project->slug)
            ->assertOk()
            ->assertSee('### Langkah 2: Fitur inti (Hari 2-3)', false);
    }

    public function test_a_chat_change_sends_the_current_plan_and_replaces_it(): void
    {
        [$user, $project] = $this->createProject();
        $before = WorkPlan::forPrompt($project->fresh());
        $oldMilestoneIds = $project->milestones->pluck('id')->all();
        $balance = (int) $project->workspace->tokens_balance;

        $result = Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project])
            ->call('sendMessage', 'Tambah fitur diskon untuk member')
            ->effects['returns'][0] ?? [];
        $this->assertTrue($result['success'] ?? false, json_encode($result));

        // 5 tokens for a change, half of a new project
        $cost = $project->workspace->transactions()->where('type', 'modification')->sole();
        $this->assertSame(-5, (int) $cost->amount);
        $this->assertStringContainsString('(-5 Token)', $cost->description);
        $this->assertSame($balance - 5, (int) $project->workspace->fresh()->tokens_balance);

        // The change prompt holds the current work plan as JSON and the change rules
        $prompt = end($this->prompts);
        $this->assertStringContainsString("RENCANA KERJA SEBELUMNYA (JSON):\n" . $before, $prompt);
        $this->assertStringContainsString('"code":"T-02","milestone":"M1","title":"Catat transaksi penjualan"', $before);
        $this->assertStringContainsString('nomori ulang "code" semua task', $prompt);
        $this->assertStringContainsString('"change_summary"', $prompt);
        $this->assertStringContainsString('## 11. Rencana Rilis per Milestone', $prompt);

        // The old plan is replaced by the new one
        $project->refresh()->load(['milestones', 'roadmaps']);
        $this->assertSame(['M1'], $project->milestones->pluck('code')->all());
        $this->assertSame(['Diskon member'], $project->milestones->pluck('name')->all());
        $this->assertSame(['T-01', 'T-02'], $project->roadmaps->pluck('code')->all());
        $this->assertSame(['T-01'], $project->roadmaps[1]->blocked_by);
        $this->assertSame(0, \App\Models\Milestone::whereIn('id', $oldMilestoneIds)->count());
        $this->assertSame('Sudah aku tambahkan diskon member.', $project->messages()->where('meta->type', 'change')->value('content'));
    }

    public function test_the_public_link_has_the_work_plan_in_indonesian(): void
    {
        [, $project] = $this->createProject();

        $this->get('/shared/project/' . $project->slug)
            ->assertOk()
            ->assertSee('Milestone: 2 · Task: 3 · Estimasi: 19 jam · Durasi: ±12 hari kerja', false)
            ->assertSee('### M1 · Fondasi (target hari ke-4)', false)
            ->assertSee('Selesai saat: Kasir bisa masuk dan mencatat transaksi.', false)
            ->assertSee('#### T-01 ★ Setup proyek & database (Hari 1-2)', false)
            ->assertSee('Estimasi: 6 jam · Role: Full-stack Developer · Tag: setup, database, a, b, c', false)
            ->assertSee('Memenuhi: FR-01, NFR-02', false)
            ->assertSee('Memblokir: T-02, T-03', false)
            ->assertSee('Diblokir oleh: T-01', false)
            ->assertSee("Sub-task:\n- [ ] Inisialisasi repo Laravel", false)
            // Nullable "No" / "Yes" from the AI is shown as Tidak / Ya
            ->assertSee('| id | BigInt | Tidak | PK |', false)
            ->assertSee('| catatan | Text | Ya | Catatan transaksi |', false);
    }

    public function test_the_ui_prompts_keep_the_important_prd_sections_of_a_long_prd(): void
    {
        $filler = fn (string $word) => str_repeat("{$word} ", 400);
        $prd = "# PRD — Kasir UMKM\n\n"
            . "## 1. Ringkasan Eksekutif\nKasir digital untuk UMKM.\n\n"
            . "## 2. Masalah, Dampak & Solusi\n" . $filler('masalah') . "\n\n"
            . "## 3. Tujuan & Metrik Keberhasilan\n" . $filler('tujuan') . "\n\n"
            . "## 4. Ruang Lingkup MVP\n- Transaksi dan laporan.\n\n"
            . "## 5. Peran Pengguna & Hak Akses\n| Peran | Hak akses utama |\n|---|---|\n| Kasir | Transaksi |\n\n"
            . "## 6. Kebutuhan Fungsional\n| ID | Kebutuhan | Peran | MoSCoW |\n|---|---|---|---|\n| FR-01 | Sistem harus mencatat transaksi. | Kasir | Must |\n\n"
            . "## 7. User Story & Kriteria Penerimaan\n**US-01 (FR-01)** Sebagai kasir, saya ingin mencatat transaksi.\n\n"
            . "## 8. Alur Bisnis Utama\n1. Kasir memindai barang.\n\n"
            . "## 9. Kebutuhan Non-Fungsional\n" . $filler('nonfungsional') . "\n\n"
            . "## 10. Integrasi, Asumsi & Risiko\n" . $filler('risiko') . "\n\n"
            . "## 11. Rencana Rilis per Milestone\n" . $filler('rilis');

        $summary = UiDesignSystem::prdSummary($prd, 4500);

        $this->assertLessThanOrEqual(4500, mb_strlen($summary));
        foreach (['# PRD — Kasir UMKM', '## 1. Ringkasan Eksekutif', '## 4. Ruang Lingkup MVP', '## 5. Peran Pengguna', '## 6. Kebutuhan Fungsional', 'FR-01', '## 7. User Story', '## 8. Alur Bisnis Utama'] as $part) {
            $this->assertStringContainsString($part, $summary);
        }
        foreach (['masalah masalah', 'nonfungsional', 'risiko risiko', 'rilis rilis'] as $left) {
            $this->assertStringNotContainsString($left, $summary);
        }
        // Document order is kept
        $this->assertLessThan(strpos($summary, '## 6. Kebutuhan Fungsional'), strpos($summary, '## 1. Ringkasan Eksekutif'));

        // Short PRDs are sent whole, PRDs without known headings are cut
        $this->assertSame("# PRD\n\n## Fitur\n- Satu", UiDesignSystem::prdSummary("# PRD\n\n## Fitur\n- Satu", 3500));
        $this->assertSame(Str::limit($filler('teks'), 100), UiDesignSystem::prdSummary($filler('teks'), 100));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @return array{0: User, 1: Project}
     */
    protected function createProject(): array
    {
        $user = $this->newUserWithWorkspace();
        $created = Livewire::actingAs($user)->test(CreateProject::class)
            ->set('description', 'Aplikasi kasir untuk UMKM')
            ->call('generateProjectBackend')
            ->effects['returns'][0] ?? [];
        $this->assertTrue($created['success'] ?? false, json_encode($created));

        $project = Project::where('slug', $created['slug'])->firstOrFail();
        $project->load(['milestones', 'roadmaps.milestone']);

        return [$user, $project];
    }

    protected function newUserWithWorkspace(): User
    {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'owner_id' => $user->id,
            'name' => 'Workspace ' . $user->id,
            'slug' => 'workspace-' . $user->id . '-' . Str::random(4),
            'tokens_balance' => 100,
        ]);
        $user->workspaces()->attach($workspace->id, ['role' => 'owner']);
        $user->update(['current_workspace_id' => $workspace->id]);

        return $user->fresh();
    }

    /** An AI answer with every kind of mess the normalizer has to clean up. */
    protected static function messySpec(): array
    {
        return [
            'title' => 'Kasir UMKM',
            'description' => 'Aplikasi kasir untuk UMKM.',
            'prd_markdown' => "# PRD — Kasir UMKM\n\n## 1. Ringkasan Eksekutif\nKasir digital untuk UMKM.\n\n## 6. Kebutuhan Fungsional\n| ID | Kebutuhan | Peran | MoSCoW |\n|---|---|---|---|\n| FR-01 | Sistem harus mencatat transaksi penjualan. | Kasir | Must |\n| FR-02 | Sistem harus menampilkan laporan harian. | Pemilik | Should |",
            'first_deployment_cost' => 150000,
            'tech_stacks' => [['layer' => 'Backend', 'name' => 'Laravel', 'icon' => '⚙️', 'description' => 'API dan halaman kasir.']],
            'milestones' => [
                ['code' => 'm1', 'name' => 'M1 · Fondasi', 'deadline_day' => 'Hari 4', 'goal' => 'Kasir bisa masuk dan mencatat transaksi.'],
                ['code' => 'Milestone 2', 'name' => 'Laporan', 'deadline_day' => 12, 'goal' => 'Pemilik melihat laporan harian.'],
            ],
            'roadmaps' => [
                [
                    'code' => 'T-1', 'milestone' => 'Milestone 1', 'title' => 'Setup proyek & database', 'time' => 'Hari 1-2',
                    'allocated_hours' => '6 jam', 'priority' => 'tinggi', 'assignee_role' => 'Full-stack Developer',
                    'tags' => ['#Setup', 'Database', 'setup', 'a', 'b', 'c', 'd'], 'requirements' => ['fr-1', 'FR-01', 'Login', 'NFR-2'],
                    'blocked_by' => ['T-1', 'T-9'], 'sub_tasks' => ['- Inisialisasi repo Laravel', '* [ ] Atur koneksi database di .env', ''],
                    'description' => 'Menyiapkan proyek sampai terhubung ke database.', 'icon' => '',
                ],
                [
                    'code' => 'T-1', 'milestone' => 'm1', 'title' => 'Catat transaksi penjualan', 'time' => 'Hari 3-4',
                    'allocated_hours' => 7.2, 'priority' => true, 'assignee_role' => 'Backend Developer', 'tags' => 'kasir',
                    'requirements' => 'FR-01', 'blocked_by' => 'T-1', 'sub_tasks' => "1. Migration transactions\n2. Form transaksi",
                    'description' => 'Kasir mencatat penjualan.', 'icon' => '🧾',
                ],
                ['code' => 'T-3', 'milestone' => 'M2 · Laporan', 'title' => '   ', 'time' => 'Hari 5'],
                [
                    'code' => 'T-4', 'milestone' => 'Laporan', 'title' => 'Laporan harian', 'time' => 'Hari 5-12',
                    'allocated_hours' => 6, 'priority' => 'normal', 'assignee_role' => 'Frontend Developer', 'tags' => ['laporan'],
                    'requirements' => ['FR-02'], 'blocked_by' => ['T-1', 'T-01', 'T-04'], 'sub_tasks' => ['Grafik penjualan harian'],
                    'description' => 'Pemilik melihat ringkasan penjualan.', 'icon' => '📊',
                ],
            ],
            'db_schemas' => [[
                'table_name' => 'transactions',
                'table_desc' => 'Menyimpan transaksi penjualan (FR-01).',
                'columns' => [
                    ['name' => 'id', 'type' => 'BigInt', 'nullable' => 'No', 'desc' => 'PK'],
                    ['name' => 'catatan', 'type' => 'Text', 'nullable' => 'Yes', 'desc' => 'Catatan transaksi'],
                ],
            ]],
            'costs' => [['type' => 'one_time', 'name' => 'Domain', 'price' => 150000]],
        ];
    }

    /** The answer to a chat change: a smaller plan that replaces the old one. */
    protected static function changedSpec(): array
    {
        return array_merge(self::messySpec(), [
            'change_summary' => 'Sudah aku tambahkan diskon member.',
            'milestones' => [['code' => 'M1', 'name' => 'Diskon member', 'deadline_day' => 3, 'goal' => 'Kasir bisa memberi diskon.']],
            'roadmaps' => [
                ['code' => 'T-01', 'milestone' => 'M1', 'title' => 'Tabel member', 'time' => 'Hari 1', 'allocated_hours' => 3, 'priority' => 'high', 'description' => 'Migration members.'],
                ['code' => 'T-02', 'milestone' => 'M1', 'title' => 'Diskon di kasir', 'time' => 'Hari 2-3', 'allocated_hours' => 5, 'blocked_by' => ['T-01'], 'description' => 'Hitung diskon.'],
            ],
        ]);
    }
}
