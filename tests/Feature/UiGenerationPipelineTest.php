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

    /** A project with three finished screens and a chat answer from the fake AI. */
    protected function studioWithScreens(array $answer, ?string $screenAnswer = null): array
    {
        $user = $this->newUserWithWorkspace();
        $project = Project::create([
            'user_id' => $user->id,
            'workspace_id' => $user->current_workspace_id,
            'title' => 'Kasir Warung',
            'slug' => 'kasir-' . Str::random(4),
            'description' => 'Kasir sederhana.',
            'prd_markdown' => '# PRD — Kasir Warung',
            'ui_platform' => 'web',
            'ui_theme' => 'teal',
            'ui_style' => UiDesignSystem::applyPreferences(['primary' => 'teal', 'neutral' => 'slate'], ['style' => 'auto', 'color' => 'teal']),
            'ui_generation_count' => 1,
        ]);
        $project->dbSchemas()->create(['table_name' => 'sales', 'table_desc' => 'Penjualan']);
        foreach (['masuk', 'beranda', 'laporan'] as $index => $slug) {
            $project->screens()->create([
                'slug' => $slug, 'name' => ucfirst($slug), 'description' => 'Layar ' . $slug, 'sort_order' => $index, 'status' => 'ready',
                'code' => '<main class="bg-slate-50"><button class="bg-teal-600 hover:bg-teal-700">Isi ' . $slug . '</button></main>',
            ]);
        }

        $this->fakeOverride = function (Request $request) use ($answer, $screenAnswer) {
            $prompt = (string) ($request->data()['messages'][0]['content'] ?? '');
            $isScreen = str_contains($prompt, 'OUTPUT: only the markup');
            $this->prompts[] = ['kind' => $isScreen ? 'screen' : 'project', 'prompt' => $prompt];
            $content = $isScreen
                ? ($screenAnswer ?? "<<<HTML\n<main>" . str_repeat('<p class="text-sm">Grafik penjualan baru.</p>', 8) . "</main>\nHTML>>>")
                : json_encode($answer);

            return Http::response(['choices' => [['message' => ['content' => $content]]]]);
        };

        return [Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project]), $project];
    }

    public function test_a_colour_change_in_the_chat_recolours_every_screen_right_away(): void
    {
        [$studio, $project] = $this->studioWithScreens([
            'title' => 'Kasir Warung', 'change_summary' => 'Warnanya jadi biru.', 'ui_only' => true, 'ui_design' => ['primary' => 'blue', 'neutral' => 'hitam'], 'ui_changes' => [],
        ]);

        $result = $studio->call('sendMessage', 'Ganti warnanya jadi biru seperti laut')->effects['returns'][0];

        $this->assertTrue($result['success'] ?? false, json_encode($result));
        $this->assertTrue($result['ui_changed']);
        $this->assertSame([], $result['screen_ids']);
        $project->refresh();
        $this->assertSame('blue', $project->ui_style['primary']);
        $this->assertSame('slate', $project->ui_style['neutral']);
        $this->assertSame('blue', $project->ui_style['choice']['color']);
        foreach ($project->screens as $screen) {
            $this->assertStringContainsString('bg-blue-600 hover:bg-blue-700', $screen->code);
            $this->assertStringNotContainsString('teal', $screen->code);
            $this->assertSame('ready', $screen->status);
        }
        // Only the look changed: the rest of the project is untouched
        $this->assertSame('# PRD — Kasir Warung', $project->prd_markdown);
        $this->assertSame(1, $project->dbSchemas()->count());
    }

    public function test_a_change_of_one_screen_edits_that_screen_and_keeps_the_old_one_visible(): void
    {
        [$studio, $project] = $this->studioWithScreens([
            'title' => 'Kasir Warung', 'change_summary' => 'Grafik ditambahkan.', 'ui_only' => true, 'ui_design' => [], 'ui_changes' => [
                ['slug' => 'beranda', 'change' => 'Tambahkan grafik penjualan di atas tombol.'],
                ['slug' => 'stok', 'name' => 'Stok', 'change' => 'Tabel stok barang.'],
            ],
        ]);
        $home = $project->screens()->where('slug', 'beranda')->first();

        $result = $studio->call('sendMessage', 'Tambah grafik di beranda dan halaman stok')->effects['returns'][0];
        $new = $project->screens()->where('slug', 'stok')->first();
        $this->assertSame([$home->id, $new->id], $result['screen_ids']);
        $this->assertStringContainsString('Layar ini belum diperbarui', $studio->html());
        $this->get("/dashboard/projects/{$project->slug}/screens/{$home->id}/preview")->assertOk()->assertSee('Isi beranda');

        $studio->call('generateScreen', $home->id);
        $studio->call('generateScreen', $new->id);

        $prompts = collect($this->prompts)->where('kind', 'screen')->pluck('prompt')->values();
        $this->assertStringContainsString('Tambahkan grafik penjualan di atas tombol.', $prompts[0]);
        $this->assertStringContainsString('Isi beranda', $prompts[0]);
        $this->assertStringContainsString('design and code ONE screen, "Stok"', $prompts[1]);
        $this->assertStringContainsString('Grafik penjualan baru', $home->fresh()->code);
        $this->assertSame('', ProjectStudio::pendingChange($project, $home));
        $this->assertStringContainsString('Isi laporan', $project->screens()->where('slug', 'laporan')->first()->code);
        $this->assertStringContainsString('Tampilannya sudah diperbarui', $project->messages()->get()->last()->content);
    }

    public function test_a_failed_edit_keeps_the_old_screen_and_can_be_retried(): void
    {
        [$studio, $project] = $this->studioWithScreens([
            'title' => 'Kasir Warung', 'change_summary' => 'Oke.', 'ui_only' => true, 'ui_design' => [], 'ui_changes' => [['slug' => 'beranda', 'change' => 'Tambahkan grafik.']],
        ], "<<<HTML\n<main>" . str_repeat('<p>Terpotong</p>', 30) . '<div class="p-');
        $home = $project->screens()->where('slug', 'beranda')->first();

        $studio->call('sendMessage', 'Tambah grafik di beranda');
        $studio->call('generateScreen', $home->id);

        $this->assertSame('failed', $home->fresh()->status);
        $this->assertStringContainsString('Isi beranda', $home->fresh()->code);
        $this->assertStringContainsString('Tambahkan grafik.', ProjectStudio::pendingChange($project, $home));
        $this->assertStringContainsString('Layar ini gagal diperbarui', $studio->html());
    }

    public function test_a_plain_colour_or_font_request_works_without_the_ai(): void
    {
        [$studio, $project] = $this->studioWithScreens([]);
        $this->fakeOverride = fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 60: SSL certificate problem');

        $result = $studio->call('sendMessage', 'perbaiki desain ui nya dong jadi warna hijau dengan font poppin bisa?')->effects['returns'][0];

        $this->assertTrue($result['success'] ?? false, json_encode($result));
        $project->refresh();
        $this->assertSame('green', $project->ui_style['primary']);
        $this->assertSame('poppins', $project->ui_style['typography']);
        $this->assertStringContainsString('bg-green-600', $project->screens()->first()->code);
        $this->assertStringContainsString("'Poppins'", UiDesignSystem::tailwindTheme($project->ui_style));

        $this->assertSame(['primary' => 'pink'], ProjectStudio::plainLookRequest('ubah warna webnya jadi warna pink')['ui_design']);
        $this->assertSame(['primary' => 'sky'], ProjectStudio::plainLookRequest('Ganti warnanya jadi biru muda')['ui_design']);
        // Anything more specific is for the AI
        foreach (['ubah tombolnya jadi hijau', 'warna beranda jadi biru', 'ganti dari biru ke hijau', 'jadi biru tua', 'jangan warna biru', 'tambah fitur diskon', 'ubah tampilannya dong'] as $text) {
            $this->assertNull(ProjectStudio::plainLookRequest($text), $text);
        }
    }

    public function test_a_blocked_network_is_explained_in_the_chat(): void
    {
        [$studio, $project] = $this->studioWithScreens([]);
        $this->fakeOverride = fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 60: SSL certificate problem');

        $studio->call('sendMessage', 'Tambah grafik di beranda');

        $this->assertStringContainsString('Coba ganti internet', $project->messages()->get()->last()->content);
        $this->assertSame(100, (int) Workspace::find($project->workspace_id)->tokens_balance);
        $this->assertSame('Coba kirim lagi ya.', ProjectStudio::failureHint('Gagal melakukan parsing JSON'));
    }

    public function test_a_look_request_that_changes_nothing_is_refunded(): void
    {
        [$studio, $project] = $this->studioWithScreens(['title' => 'Kasir Warung', 'ui_only' => true, 'ui_changes' => [['slug' => 'masuk', 'change' => '']]]);

        $result = $studio->call('sendMessage', 'Bikin lebih bagus')->effects['returns'][0];

        $this->assertArrayHasKey('error', $result);
        $this->assertSame(100, (int) Workspace::find($project->workspace_id)->tokens_balance);
    }

    public function test_a_website_becomes_a_mobile_app_on_every_screen_without_waiting_for_the_ai(): void
    {
        [$studio, $project] = $this->studioWithScreens([]);

        $result = $studio->call('sendMessage', 'aku mau ubah layout website yg sekarang jadi mobile apps ya')->effects['returns'][0];

        $this->assertTrue($result['success'] ?? false, json_encode($result));
        $this->assertSame([], $this->prompts);
        $this->assertSame('mobile', $project->fresh()->ui_platform);
        $this->assertCount(3, $result['screen_ids']);
        foreach ($result['screen_ids'] as $id) {
            $studio->call('generateScreen', $id);
        }
        $this->assertCount(3, $this->prompts);
        foreach ($this->prompts as $item) {
            $this->assertStringContainsString('native mobile app screen', $item['prompt']);
            $this->assertStringContainsString('PLATFORM LAYOUT', $item['prompt']);
        }
        $this->assertSame(3, $project->screens()->where('status', 'ready')->where('code', 'like', '%Grafik penjualan baru%')->count());

        foreach (['kirim notifikasi ke hp', 'ubah tampilannya jadi mobile dan tambah grafik', 'jangan ubah tampilan jadi mobile', 'tambah login versi android'] as $text) {
            $this->assertNull(ProjectStudio::plainLookRequest($text), $text);
        }
        $this->assertNull(ProjectStudio::plainLookRequest('ubah tampilan jadi mobile', 'mobile'));
    }

    public function test_a_phone_drawn_by_the_ai_and_a_cut_off_conversion_are_done_again(): void
    {
        [$studio, $project] = $this->studioWithScreens([]);
        $home = $project->screens()->where('slug', 'beranda')->first();
        $studio->call('sendMessage', 'ubah tampilan website jadi mobile');
        $page = fn (string $start) => "<<<HTML\n<main>{$start}" . str_repeat('<p>Isi beranda baru</p>', 20) . "</main>\nHTML>>>";
        $answers = ["<<<HTML\n<main><div><div>" . str_repeat('<p>Terpotong</p>', 30), $page('<div><span>9:41</span></div>'), $page('')];
        $prompts = [];
        $this->fakeOverride = function (Request $request) use (&$answers, &$prompts) {
            $prompts[] = $request->data()['messages'][0]['content'];

            return Http::response(['choices' => [['message' => ['content' => array_shift($answers)]]]]);
        };

        $studio->call('generateScreen', $home->id);

        $this->assertSame([], $answers);
        $this->assertSame('ready', $home->fresh()->status);
        $this->assertStringNotContainsString('9:41', $home->fresh()->code);
        $this->assertStringContainsString('NEVER draw a phone body', $prompts[0]);
        $this->assertStringContainsString('design and code ONE screen', $prompts[1]);
        $this->assertStringContainsString('under 9000 characters', $prompts[1]);
        $this->assertStringContainsString('Leave them out completely', $prompts[2]);
        $this->assertTrue(ProjectStudio::drawsDevice('<div class="rounded-[2.5rem] border-[10px] border-black">'));
        $this->assertFalse(ProjectStudio::drawsDevice('<div class="rounded-2xl border p-4">Buka 09.00</div>'));
    }

    public function test_a_change_for_the_whole_app_reaches_every_screen(): void
    {
        // The AI gives one instruction for all screens
        [$studio, $project] = $this->studioWithScreens(['ui_only' => true, 'change_summary' => 'Oke.', 'ui_all' => 'Pakai mode gelap.', 'ui_changes' => []]);
        $result = $studio->call('sendMessage', 'bikin mode gelap')->effects['returns'][0];
        $this->assertCount(3, $result['screen_ids'] ?? [], json_encode($result));
        $this->assertCount(1, $this->prompts);
        $this->assertStringNotContainsString('PRD — Kasir Warung', $this->prompts[0]['prompt']);

        // The AI only lists one screen although the user asked for all of them
        [$studio, $project] = $this->studioWithScreens(['ui_only' => true, 'change_summary' => 'Oke.', 'ui_changes' => [['slug' => 'beranda', 'change' => 'Judul lebih besar.']]]);
        $result = $studio->call('sendMessage', 'besarkan judul di semua layar')->effects['returns'][0];
        $this->assertCount(3, $result['screen_ids'] ?? []);
        $this->assertFalse(ProjectStudio::asksForEveryScreen('tambah filter di semua transaksi'));
    }

    public function test_broken_ai_answers_are_tried_again(): void
    {
        [$studio, $project] = $this->studioWithScreens([]);
        $home = $project->screens()->where('slug', 'beranda')->first();
        $spec = self::spec('Kasir Warung', 'Kasir // versi baru.', []);
        unset($spec['costs']);
        $project->costs()->create(['type' => 'one_time', 'name' => 'Domain', 'price' => 1]);
        $answers = [
            'ini bukan JSON',                    // look prompt
            '{"title": rusak',                   // full prompt, first attempt
            json_encode($spec + ['change_summary' => 'Oke.', 'ui_changes' => [['slug' => 'beranda', 'change' => 'Tambah diskon.']]], JSON_UNESCAPED_SLASHES),
            "<<<HTML\n<main>" . str_repeat('<p>Terpotong</p>', 30) . '<div class="p-', // screen, cut off
            "<<<HTML\n<main>" . str_repeat('<p>Diskon baru</p>', 30) . "</main>\nHTML>>>",
        ];
        $this->fakeOverride = function () use (&$answers) {
            return Http::response(['choices' => [['message' => ['content' => array_shift($answers)]]]]);
        };

        $result = $studio->call('sendMessage', 'Tambah fitur diskon')->effects['returns'][0];
        $this->assertTrue($result['success'] ?? false, json_encode($result));
        $this->assertSame('Kasir // versi baru.', $project->fresh()->description);
        // Parts missing from the answer keep their content
        $this->assertSame(1, $project->dbSchemas()->count());
        $this->assertSame(1, $project->costs()->count());

        $studio->call('generateScreen', $home->id);
        $this->assertSame([], $answers);
        $this->assertStringContainsString('Diskon baru', $home->fresh()->code);
    }

    public function test_screens_wait_when_the_network_is_blocked_and_the_done_message_follows_a_retry(): void
    {
        [$studio, $project] = $this->studioWithScreens(['ui_only' => true, 'change_summary' => 'Oke.', 'ui_changes' => [['slug' => 'beranda', 'change' => 'Tambah grafik.']]]);
        $home = $project->screens()->where('slug', 'beranda')->first();
        $studio->call('sendMessage', 'Tambah grafik di beranda');
        $good = $this->fakeOverride;

        $this->fakeOverride = fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 60: SSL certificate problem');
        $result = $studio->call('generateScreen', $home->id)->effects['returns'][0];
        $this->assertTrue($result['blocked'] ?? false);
        $this->assertSame('pending', $home->fresh()->status);

        $this->fakeOverride = fn () => Http::response(['choices' => [['message' => ['content' => 'maaf']]]]);
        $studio->call('generateScreen', $home->id);
        $this->assertStringContainsString('1 layar gagal', $project->messages()->get()->last()->content);
        $count = $project->messages()->count();

        $this->fakeOverride = $good;
        $studio->call('generateScreen', $home->id);
        $this->assertSame($count, $project->messages()->count());
        $this->assertStringContainsString('Tampilannya sudah diperbarui', $project->messages()->get()->last()->content);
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
