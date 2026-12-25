<?php

namespace Tests\Feature;

use App\Livewire\CreateProject;
use App\Livewire\ProjectDetail;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ProjectStudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The change ideas above the studio chat input are written by the AI for each project (with the spec,
 * so no extra AI call), renewed after every chat change, and general ones are shown for older projects.
 */
class ChatSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    protected array $prompts = [];

    /** What the fake AI puts in "next_suggestions" of a change answer (null = leave the field out). */
    protected ?array $changeSuggestions = ['Tambah rekap kehadiran per semester', 'Kirim notifikasi ke dosen saat mahasiswa izin'];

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

            $spec = [
                'title' => 'SIPRES-QR',
                'description' => 'Presensi mahasiswa dengan QR code.',
                'prd_markdown' => "# PRD — SIPRES-QR\n\n## 1. Ringkasan Eksekutif\nPresensi dengan QR code.",
                'tech_stacks' => [['layer' => 'Backend', 'name' => 'Laravel', 'icon' => '⚙️', 'description' => 'API presensi.']],
                // Messy on purpose: list markers, quotes, final periods, a duplicate, a too-short and a non-string item
                'next_suggestions' => ['1. Batasi scan QR hanya di area kampus.', '- "Tambah izin sakit dengan unggah surat"', 'batasi scan QR hanya di area kampus', 'Ok', 42, '• Ekspor rekap ke Excel'],
            ];
            if (str_contains($prompt, 'PERMINTAAN PERUBAHAN DARI PENGGUNA')) {
                $spec['change_summary'] = 'Sudah aku batasi scan QR di area kampus.';
                unset($spec['next_suggestions']);
                if ($this->changeSuggestions !== null) {
                    $spec['next_suggestions'] = $this->changeSuggestions;
                }
            }

            return Http::response(['choices' => [['message' => ['content' => json_encode($spec)]]]]);
        });
    }

    public function test_a_new_project_gets_its_own_cleaned_up_ideas(): void
    {
        [$user, $project] = $this->createProject();

        // Both prompts ask for the ideas
        $this->assertStringContainsString('`next_suggestions`: TEPAT 3 ide perubahan', $this->prompts[0]);
        $this->assertStringContainsString('"next_suggestions": [', $this->prompts[0]);

        $this->assertSame(
            ['Batasi scan QR hanya di area kampus', 'Tambah izin sakit dengan unggah surat', 'Ekspor rekap ke Excel'],
            $project->chat_suggestions
        );

        Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project])
            ->assertSee('Ide perubahan untuk proyek ini')
            ->assertSee('Batasi scan QR hanya di area kampus')
            ->assertSee('Ekspor rekap ke Excel')
            ->assertDontSee('Tambah fitur pembayaran online')
            ->assertDontSee('login Google');
    }

    public function test_a_chat_change_renews_the_ideas(): void
    {
        [$user, $project] = $this->createProject();

        $this->sendChange($user, $project, 'Batasi scan QR hanya di area kampus');

        $this->assertStringContainsString('jangan menyarankan lagi perubahan yang baru saja diminta', end($this->prompts));
        $this->assertSame(['Tambah rekap kehadiran per semester', 'Kirim notifikasi ke dosen saat mahasiswa izin'], $project->fresh()->chat_suggestions);
    }

    public function test_without_new_ideas_the_old_ones_stay_minus_the_one_just_sent(): void
    {
        $this->changeSuggestions = null;
        [$user, $project] = $this->createProject();

        $this->sendChange($user, $project, 'Batasi scan QR hanya di area kampus.');

        $this->assertSame(['Tambah izin sakit dengan unggah surat', 'Ekspor rekap ke Excel'], $project->fresh()->chat_suggestions);
    }

    public function test_an_older_project_shows_the_general_ideas(): void
    {
        [$user, $project] = $this->createProject();
        $project->update(['chat_suggestions' => null]);

        Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project->fresh()])
            ->assertSee('Ide perubahan')
            ->assertDontSee('Ide perubahan untuk proyek ini')
            ->assertSee(ProjectStudio::GENERAL_SUGGESTIONS[0]);
    }

    public function test_clean_suggestions_accepts_a_multi_line_string_and_ignores_other_types(): void
    {
        $this->assertSame(['Tambah fitur A', 'Hapus fitur B'], ProjectStudio::cleanSuggestions("* tambah fitur A\n2) Hapus fitur B;\n"));
        $this->assertSame([], ProjectStudio::cleanSuggestions(null));
        $this->assertSame([], ProjectStudio::cleanSuggestions(['   ', str_repeat('panjang ', 20)]));
        $this->assertCount(3, ProjectStudio::cleanSuggestions(['Ide satu', 'Ide dua', 'Ide tiga', 'Ide empat']));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    protected function sendChange(User $user, Project $project, string $text): void
    {
        $result = Livewire::actingAs($user)->test(ProjectDetail::class, ['project' => $project])
            ->call('sendMessage', $text)
            ->effects['returns'][0] ?? [];
        $this->assertTrue($result['success'] ?? false, json_encode($result));
    }

    /**
     * @return array{0: User, 1: Project}
     */
    protected function createProject(): array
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
        $user = $user->fresh();

        $created = Livewire::actingAs($user)->test(CreateProject::class)
            ->set('description', 'Sistem presensi mahasiswa berbasis QR code')
            ->call('generateProjectBackend')
            ->effects['returns'][0] ?? [];
        $this->assertTrue($created['success'] ?? false, json_encode($created));

        return [$user, Project::where('slug', $created['slug'])->firstOrFail()];
    }
}
