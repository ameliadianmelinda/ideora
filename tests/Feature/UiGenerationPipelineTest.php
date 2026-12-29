<?php

namespace Tests\Feature;

use App\Livewire\CreateProject;
use App\Livewire\ProjectDetail;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ProjectStudio;
use App\Services\UiDesignSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The UI generator must send the shared design standards with every screen request and adapt the
 * design direction to each project. Runs the real flow (new user, new project, studio) with a fake AI
 * that records every prompt.
 */
class UiGenerationPipelineTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{kind: string, prompt: string}> */
    protected array $prompts = [];

    protected array $scenario = [];

    /** Optional replacement for the fake AI (Laravel runs every registered fake, so tests swap behaviour here). */
    protected ?\Closure $fakeOverride = null;

    public function test_the_preview_page_carries_the_script_that_makes_it_clickable(): void
    {
        $page = \App\Services\ProjectStudio::previewDocument('<main><a href="#screen:beranda">Beranda</a></main>');

        $this->assertStringContainsString('<a href="#screen:beranda">Beranda</a>', $page);
        $this->assertStringContainsString("type: 'ideora-nav'", $page);
        // A closing tag inside the script would end it early and print the rest on the page
        $this->assertSame(2, substr_count($page, '</script>'));
    }

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ai.provider' => 'openai',
            'services.ai.providers.openai' => ['key' => 'test-key', 'model' => 'test-model'],
        ]);

        Http::fake(function (Request $request) {
            if ($this->fakeOverride) {
                return ($this->fakeOverride)($request);
            }

            $prompt = (string) ($request->data()['messages'][0]['content'] ?? '');

            if (str_contains($prompt, 'TASK 2 - DESIGN DIRECTION')) {
                $kind = 'plan';
                $content = json_encode(['design' => $this->scenario['design'], 'screens' => $this->scenario['screens']]);
            } elseif (str_contains($prompt, 'design and code ONE screen')) {
                $kind = 'screen';
                $content = "<<<HTML\n<div class=\"min-h-screen p-6\">" . str_repeat('<p class="text-sm text-slate-600">Konten layar contoh untuk pengujian.</p>', 6) . "</div>\nHTML>>>";
            } else {
                $kind = 'project';
                $content = json_encode($this->scenario['spec']);
            }

            $this->prompts[] = ['kind' => $kind, 'prompt' => $prompt];

            return Http::response(['choices' => [['message' => ['content' => $content]]]]);
        });
    }

    public static function scenarios(): array
    {
        return [
            'food pre-order, mobile' => [[
                'platform' => 'mobile',
                'idea' => 'Aplikasi pre-order makanan kantin kampus agar mahasiswa tidak antre',
                'spec' => self::spec('Kantin Kampus Pre-Order', 'Mahasiswa memesan makanan kantin sebelum jam istirahat dan mengambilnya tanpa antre.', ['menus', 'orders', 'tenants']),
                'design' => ['primary' => 'amber', 'neutral' => 'stone', 'typography' => 'editorial', 'radius' => 'soft', 'surface' => 'tinted', 'density' => 'comfortable', 'imagery' => 'photography', 'mood' => 'warm, energetic, student-friendly'],
                'screens' => [
                    ['slug' => 'beranda', 'name' => 'Beranda', 'description' => 'Daftar stan dan menu populer.'],
                    ['slug' => 'menu', 'name' => 'Menu', 'description' => 'Menu stan dengan stok.'],
                    ['slug' => 'pesanan', 'name' => 'Pesanan', 'description' => 'Status pesanan aktif.'],
                ],
            ]],
            'clinic finance admin, web' => [[
                'platform' => 'web',
                'idea' => 'Dashboard keuangan klinik untuk memantau tagihan pasien dan klaim asuransi',
                'spec' => self::spec('Klinik Finance Hub', 'Admin klinik memantau tagihan pasien, klaim asuransi, dan arus kas harian.', ['invoices', 'claims', 'patients']),
                'design' => ['primary' => 'teal', 'neutral' => 'slate', 'typography' => 'technical', 'radius' => 'crisp', 'surface' => 'white', 'density' => 'compact', 'imagery' => 'data', 'mood' => 'precise, calm, trustworthy'],
                'screens' => [
                    ['slug' => 'dashboard', 'name' => 'Dashboard', 'description' => 'Ringkasan tagihan dan klaim.'],
                    ['slug' => 'tagihan', 'name' => 'Tagihan', 'description' => 'Tabel tagihan pasien.'],
                    ['slug' => 'klaim', 'name' => 'Klaim', 'description' => 'Status klaim asuransi.'],
                ],
            ]],
            'online course, web' => [[
                'platform' => 'web',
                'idea' => 'Platform kursus online untuk siswa SMA belajar coding',
                'spec' => self::spec('KodeKita Academy', 'Siswa SMA mengikuti kelas coding interaktif dan memantau progres belajar.', ['courses', 'lessons', 'enrollments']),
                'design' => ['primary' => 'violet', 'neutral' => 'zinc', 'typography' => 'friendly', 'radius' => 'balanced', 'surface' => 'neutral', 'density' => 'comfortable', 'imagery' => 'iconography', 'mood' => 'encouraging, playful, focused'],
                'screens' => [
                    ['slug' => 'masuk', 'name' => 'Masuk', 'description' => 'Form masuk siswa.'],
                    ['slug' => 'kelas', 'name' => 'Kelas', 'description' => 'Katalog kelas coding.'],
                    ['slug' => 'progres', 'name' => 'Progres', 'description' => 'Progres belajar siswa.'],
                ],
            ]],
            'invalid AI direction falls back to defaults' => [[
                'platform' => 'mobile',
                'idea' => 'Aplikasi pencatat servis motor untuk bengkel kecil',
                'spec' => self::spec('Bengkel Pintar', 'Bengkel mencatat servis motor pelanggan dan mengingatkan jadwal servis berikutnya.', ['customers', 'services']),
                'design' => ['primary' => 'neon-green', 'neutral' => 'black', 'typography' => 'comic', 'radius' => 'huge', 'surface' => 'dark', 'density' => 'airy', 'imagery' => 'video', 'mood' => '<script>alert(1)</script>'],
                'screens' => [
                    ['slug' => 'servis', 'name' => 'Servis', 'description' => 'Daftar servis hari ini.'],
                    ['slug' => 'pelanggan', 'name' => 'Pelanggan', 'description' => 'Data pelanggan.'],
                ],
            ]],
        ];
    }

    #[DataProvider('scenarios')]
    public function test_every_generation_uses_the_shared_standards_and_a_project_specific_direction(array $scenario): void
    {
        $this->scenario = $scenario;
        $user = $this->newUserWithWorkspace();

        // 1. A new project is created from the idea (PRD generation)
        $created = Livewire::actingAs($user)->test(CreateProject::class)
            ->set('description', $scenario['idea'])
            ->call('generateProjectBackend')
            ->effects['returns'][0] ?? [];
        $this->assertTrue($created['success'] ?? false, json_encode($created));
        $project = Project::where('slug', $created['slug'])->firstOrFail();

        // 2. The studio plans the UI: the plan prompt asks for a design direction for THIS product
        $studio = Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project]);
        $started = $studio->call('startUi', $scenario['platform'])->effects['returns'][0] ?? [];
        $this->assertTrue($started['success'] ?? false, json_encode($started));

        $plan = collect($this->prompts)->where('kind', 'plan')->values();
        $this->assertCount(1, $plan);
        $this->assertStringContainsString($scenario['spec']['title'], $plan[0]['prompt']);
        $this->assertStringContainsString('Different products must look different', $plan[0]['prompt']);

        // 3. The validated direction is stored on the project (with the user's choice, here "auto")
        $expected = UiDesignSystem::resolveDirection($scenario['design']);
        $project->refresh();
        $this->assertSame($expected + ['choice' => ['style' => 'auto', 'color' => 'auto']], $project->ui_style);
        $this->assertSame($expected['primary'], $project->ui_theme);

        // 4. Every screen request carries the shared standards and the project's own direction
        foreach ($started['screen_ids'] as $id) {
            $studio->call('generateScreen', $id);
        }
        $screenPrompts = collect($this->prompts)->where('kind', 'screen')->pluck('prompt');
        $this->assertCount(count($started['screen_ids']), $screenPrompts);

        $standards = UiDesignSystem::standards();
        $typography = config("ui_generation.typography.{$expected['typography']}");
        foreach ($screenPrompts as $prompt) {
            $this->assertStringContainsString($standards, $prompt);
            $this->assertStringContainsString("Primary color ({$expected['primary']})", $prompt);
            $this->assertStringContainsString("Typography ({$expected['typography']}): sans {$typography['sans']}, display {$typography['display']}", $prompt);
            $this->assertStringContainsString("Shape ({$expected['radius']})", $prompt);
            $this->assertStringContainsString("Imagery ({$expected['imagery']})", $prompt);
            $this->assertStringContainsString($scenario['spec']['title'], $prompt);
            $this->assertStringNotContainsString('{{', $prompt);
        }
        $this->assertSame(0, $project->screens()->where('status', '!=', 'ready')->count());

        // 5. The preview loads the fonts of the project's typography
        $screen = $project->screens()->first();
        $this->actingAs($user)
            ->get("/dashboard/projects/{$project->slug}/screens/{$screen->id}/preview")
            ->assertOk()
            ->assertSee($typography['fonts'], false)
            ->assertHeader('Content-Security-Policy', 'sandbox allow-scripts; ' . ProjectStudio::PREVIEW_CSP);
    }

    public function test_projects_get_different_directions_but_the_same_standards(): void
    {
        $prompts = [];
        foreach (self::scenarios() as [$scenario]) {
            $this->prompts = [];
            $this->scenario = $scenario;
            $user = $this->newUserWithWorkspace();
            $project = Project::create([
                'user_id' => $user->id,
                'workspace_id' => $user->current_workspace_id,
                'title' => $scenario['spec']['title'],
                'slug' => Str::slug($scenario['spec']['title']) . '-' . Str::random(4),
                'description' => $scenario['spec']['description'],
                'prd_markdown' => $scenario['spec']['prd_markdown'],
            ]);

            $studio = Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project]);
            $ids = $studio->call('startUi', $scenario['platform'])->effects['returns'][0]['screen_ids'];
            $studio->call('generateScreen', $ids[0]);
            $prompts[$scenario['spec']['title']] = collect($this->prompts)->firstWhere('kind', 'screen')['prompt'];
        }

        $directions = collect($prompts)->map(fn ($prompt) => Str::between($prompt, 'PROJECT DESIGN DIRECTION', 'PLATFORM LAYOUT'));
        $this->assertSame($directions->count(), $directions->unique()->count(), 'Every project should get its own design direction');
        foreach ($prompts as $prompt) {
            $this->assertStringContainsString(UiDesignSystem::standards(), $prompt);
        }
    }

    public function test_the_users_style_and_color_choice_overrides_the_ai(): void
    {
        $this->scenario = self::scenarios()['food pre-order, mobile'][0]; // the AI proposes amber + editorial
        $user = $this->newUserWithWorkspace();
        $project = Project::create([
            'user_id' => $user->id,
            'workspace_id' => $user->current_workspace_id,
            'title' => $this->scenario['spec']['title'],
            'slug' => 'kantin-' . Str::random(4),
            'description' => $this->scenario['spec']['description'],
            'prd_markdown' => $this->scenario['spec']['prd_markdown'],
        ]);

        $studio = Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project]);
        $started = $studio->call('startUi', 'web', 'professional', 'rose')->effects['returns'][0] ?? [];
        $this->assertTrue($started['success'] ?? false, json_encode($started));

        // The plan prompt tells the AI what the user picked
        $plan = collect($this->prompts)->firstWhere('kind', 'plan')['prompt'];
        $this->assertStringContainsString('USER CHOICES', $plan);
        $this->assertStringContainsString('"Profesional & data"', $plan);
        $this->assertStringContainsString('rose as the primary color', $plan);

        // ...and the choice wins over the AI's own proposal
        $style = $project->fresh()->ui_style;
        $this->assertSame('rose', $style['primary']);
        $this->assertSame('technical', $style['typography']);
        $this->assertSame('crisp', $style['radius']);
        $this->assertSame('compact', $style['density']);
        $this->assertSame(['style' => 'professional', 'color' => 'rose'], $style['choice']);

        $studio->call('generateScreen', $started['screen_ids'][0]);
        $screen = collect($this->prompts)->firstWhere('kind', 'screen')['prompt'];
        $this->assertStringContainsString('Primary color (rose)', $screen);
        $this->assertStringContainsString('Typography (technical)', $screen);
        $this->assertStringContainsString(UiDesignSystem::standards(), $screen);

        // Unknown choices fall back to "auto"
        $this->assertSame(['style' => 'auto', 'color' => 'auto'], UiDesignSystem::preferences('neon', '<b>'));
    }

    public function test_a_screen_is_retried_once_when_the_ai_gateway_times_out(): void
    {
        $this->assertTrue(ProjectStudio::isTransientError('{"error":{"code":"bad_gateway","message":"http2: timeout awaiting response headers"}}'));
        $this->assertFalse(ProjectStudio::isTransientError('Kode tampilan dari AI tidak lengkap.'));

        $this->scenario = self::scenarios()['online course, web'][0];
        $user = $this->newUserWithWorkspace();
        $project = Project::create([
            'user_id' => $user->id,
            'workspace_id' => $user->current_workspace_id,
            'title' => 'Retry Test',
            'slug' => 'retry-' . Str::random(4),
            'description' => 'Tes ulang otomatis.',
            'prd_markdown' => '# PRD',
            'ui_platform' => 'web',
            'ui_style' => UiDesignSystem::resolveDirection([]),
        ]);
        $screen = $project->screens()->create(['slug' => 'kelas', 'name' => 'Kelas', 'status' => 'pending']);

        $calls = 0;
        $this->fakeOverride = function () use (&$calls) {
            $calls++;
            if ($calls === 1) {
                return Http::response(['error' => ['code' => 'bad_gateway', 'message' => 'timeout awaiting response headers']], 502);
            }

            return Http::response(['choices' => [['message' => ['content' => "<<<HTML\n<div class=\"p-6\">" . str_repeat('<p class="text-sm">Konten kelas coding.</p>', 8) . "</div>\nHTML>>>"]]]]);
        };

        Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project])->call('generateScreen', $screen->id);

        $this->assertSame(2, $calls);
        $this->assertSame('ready', $screen->fresh()->status);
    }

    public function test_direction_values_from_the_ai_are_validated(): void
    {
        $direction = UiDesignSystem::resolveDirection(['primary' => 'TEAL', 'typography' => 'comic', 'mood' => '<b>calm</b> & "bold"']);

        $this->assertSame('teal', $direction['primary']);
        $this->assertSame(config('ui_generation.default_direction.typography'), $direction['typography']);
        $this->assertSame('bcalmb bold', $direction['mood']);

        // Projects generated before directions existed keep their look
        $legacy = UiDesignSystem::resolveDirection(null, 'amber', true);
        $this->assertSame('amber', $legacy['primary']);
        $this->assertSame('editorial', $legacy['typography']);
    }

    public function test_unknown_photos_are_replaced_and_gradients_use_tailwind_v4_names(): void
    {
        $known = UiDesignSystem::photoIds()[0];
        $html = ProjectStudio::polishMarkup('<img src="https://images.unsplash.com/photo-' . $known . '?w=10"><img src="https://images.unsplash.com/photo-1234567890-abcdef?w=10"><div class="bg-gradient-to-r"></div>');

        $this->assertStringContainsString('photo-' . $known, $html);
        $this->assertStringNotContainsString('photo-1234567890-abcdef', $html);
        $this->assertStringContainsString('bg-linear-to-r', $html);
    }

    public function test_the_studio_keeps_its_alpine_state_when_the_page_rerenders(): void
    {
        // Livewire morphs the page after every action. If the text of the root x-data changed, Alpine would
        // start a fresh state while the screen queue keeps running on the old one, and the page would say
        // "layar belum dibuat / Lanjutkan" in the middle of a generation.
        $this->scenario = self::scenarios()['food pre-order, mobile'][0];
        $user = $this->newUserWithWorkspace();
        $project = Project::create([
            'user_id' => $user->id,
            'workspace_id' => $user->current_workspace_id,
            'title' => 'Kantin Lama',
            'slug' => 'kantin-lama-' . Str::random(4),
            'description' => 'Ide awal kantin.',
            'prd_markdown' => "# PRD — Kantin Lama\n\n## Fitur Utama\n- Pesan makanan sebelum istirahat.",
        ]);
        $rootXData = fn (string $html) => preg_match('/\bx-data="([^"]*)"/', $html, $match) ? $match[1] : null;

        $studio = Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project]);
        $html = $studio->html();
        $before = $rootXData($html);
        $this->assertNotNull($before);
        // The whole object is inside the attribute (a double quote in it would cut the attribute short)
        $this->assertStringEndsWith('}', trim($before));
        $this->assertStringContainsString('data-tab="prd"', $html);
        $this->assertStringContainsString('Sudah sesuai dengan idemu?', $html);
        $this->assertStringContainsString('Coba aplikasimu sebelum dibangun', $html);

        // Plan the screens, build one of them, then change the project through the chat (new title)
        $started = $studio->call('startUi', 'mobile')->effects['returns'][0] ?? [];
        $this->assertTrue($started['success'] ?? false, json_encode($started));
        $studio->call('generateScreen', $started['screen_ids'][0]);
        $changed = $studio->call('sendMessage', 'Ganti nama proyeknya')->effects['returns'][0] ?? [];
        $this->assertTrue($changed['success'] ?? false, json_encode($changed));

        $html = $studio->html();
        $this->assertSame($before, $rootXData($html));
        $this->assertStringContainsString('data-tab="ui"', $html);
        $this->assertStringContainsString('data-selected="' . $started['screen_ids'][0] . '"', $html);
        $this->assertStringContainsString('data-platform="mobile"', $html);
        $this->assertStringContainsString('data-title="Kantin Kampus Pre-Order"', $html);
        $this->assertStringContainsString('2 dari 3 layar belum dibuat', $html);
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

    protected static function spec(string $title, string $description, array $tables): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'prd_markdown' => "# PRD — {$title}\n\n## Ringkasan\n{$description}\n\n## Fitur Utama\n- Fitur inti sesuai deskripsi.",
            'first_deployment_cost' => 0,
            'tech_stacks' => [
                ['layer' => 'Frontend', 'name' => 'React.js', 'icon' => '🌐', 'description' => 'UI'],
                ['layer' => 'Backend', 'name' => 'Laravel', 'icon' => '⚙️', 'description' => 'API'],
            ],
            'roadmaps' => [['title' => 'Setup', 'time' => 'Hari 1', 'icon' => '⚙️', 'description' => 'Install']],
            'db_schemas' => array_map(fn ($table) => [
                'table_name' => $table,
                'table_desc' => 'Tabel ' . $table,
                'columns' => [['name' => 'id', 'type' => 'BigInt', 'nullable' => 'No', 'desc' => 'PK']],
            ], $tables),
            'costs' => [['type' => 'one_time', 'name' => 'Domain', 'price' => 150000]],
        ];
    }
}
