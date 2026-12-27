<?php

namespace Tests\Feature;

use App\Models\Inbox;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The help popup: a short guide, and questions that reach the team (/admin/support) and come back
 * answered in the asker's inbox.
 */
class HelpPopupTest extends TestCase
{
    use RefreshDatabase;

    protected const QUESTION = 'Kenapa tombol Generate PRD di halaman proyek baru tidak bisa diklik sama sekali?';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['logging.default' => 'null']);
    }

    protected function member(string $email = 'budi@ideora.test'): User
    {
        $user = User::factory()->create(['name' => 'Budi', 'email' => $email]);
        $workspace = Workspace::create(['name' => 'Ruang Budi', 'slug' => 'ruang-' . $user->id, 'owner_id' => $user->id, 'tokens_balance' => 40]);
        $user->workspaces()->attach($workspace->id, ['role' => 'owner']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user->fresh();
    }

    protected function admin(): User
    {
        $admin = User::factory()->create(['name' => 'Admin']);
        $admin->forceFill(['role' => User::ROLE_ADMIN])->save();

        return $admin;
    }

    protected function ask(User $user, mixed $message = self::QUESTION): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->postJson(route('help.ask'), ['message' => $message]);
    }

    public function test_the_popup_is_on_every_dashboard_page(): void
    {
        $user = $this->member();

        foreach (['/dashboard', '/dashboard/new', '/dashboard/inbox'] as $path) {
            $this->actingAs($user)->get($path)->assertOk()->assertSeeInOrder(['Cara kerja token', 'Pertanyaan umum', 'Pertanyaanmu']);
        }
    }

    public function test_a_question_waits_for_the_team_and_stays_out_of_the_own_inbox(): void
    {
        $user = $this->member();

        $this->ask($user)->assertCreated();

        $question = Inbox::sole();
        $this->assertSame([Inbox::TYPE_SUPPORT, Inbox::SUPPORT_OPEN, self::QUESTION, false, $user->id], [
            $question->type, $question->invitation_status, $question->content, $question->unread, $question->user_id,
        ]);
        $this->assertStringStartsWith('Kenapa tombol Generate PRD', $question->subject);

        $this->actingAs($user)->get('/dashboard/inbox')->assertOk()->assertDontSee('Kenapa tombol Generate PRD');
    }

    public function test_an_incomplete_question_is_refused(): void
    {
        $user = $this->member();

        foreach (['', 'pendek', str_repeat('a', 2001), ['array']] as $message) {
            $this->ask($user, $message)->assertUnprocessable()->assertJsonValidationErrors('message');
        }

        $this->assertSame(0, Inbox::count());
        $this->app['auth']->forgetGuards();
        $this->postJson(route('help.ask'), ['message' => self::QUESTION])->assertUnauthorized();
    }

    public function test_a_user_can_send_five_questions_an_hour(): void
    {
        $user = $this->member();

        foreach (range(1, 5) as $i) {
            $this->ask($user)->assertCreated();
        }

        $this->ask($user)->assertTooManyRequests()->assertJsonValidationErrors('message');
        $this->assertSame(5, Inbox::count());

        $this->travel(61)->minutes();
        $this->ask($user)->assertCreated();
    }

    public function test_an_admin_answers_and_the_reply_reaches_the_inbox(): void
    {
        $user = $this->member();
        $this->ask($user);
        $question = Inbox::sole();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.support'))->assertOk()
            ->assertSee(self::QUESTION)->assertSee('1 menunggu balasan')->assertSee($user->email);

        $this->actingAs($admin)->from(route('admin.support'))
            ->post(route('admin.support.reply', $question->id), ['reply' => 'Isi idenya minimal 10 karakter dulu ya.'])
            ->assertRedirect(route('admin.support'))->assertSessionHas('success');

        $reply = Inbox::where('type', Inbox::TYPE_SUPPORT_REPLY)->sole();
        $this->assertSame([$user->id, true], [$reply->user_id, $reply->unread]);
        $this->assertStringContainsString('Isi idenya minimal 10 karakter dulu ya.', $reply->content);
        $this->assertStringContainsString(self::QUESTION, $reply->content);
        $this->assertSame(Inbox::SUPPORT_ANSWERED, $question->fresh()->invitation_status);

        $this->actingAs($user)->get('/dashboard/inbox')->assertSee('Isi idenya minimal 10 karakter');
        $this->actingAs($admin)->get(route('admin.support'))->assertSee('Semua sudah dibalas');
    }

    public function test_the_question_list_can_be_searched(): void
    {
        $user = $this->member();
        $this->ask($user);
        $admin = $this->admin();

        foreach ([mb_substr(self::QUESTION, 0, 12), $user->email] as $term) {
            $this->actingAs($admin)->get(route('admin.support', ['q' => $term]))->assertOk()->assertSee(self::QUESTION);
        }
        $this->get(route('admin.support', ['q' => 'zzqq']))->assertOk()->assertSee('Pesan tidak ditemukan')->assertDontSee(self::QUESTION);
        $this->get('/admin/support?q[]=x')->assertOk()->assertSee(self::QUESTION);
    }

    public function test_an_empty_reply_is_refused(): void
    {
        $this->ask($this->member());
        $question = Inbox::sole();

        $this->actingAs($this->admin())->post(route('admin.support.reply', $question->id), ['reply' => ' '])
            ->assertSessionHasErrors('reply', null, 'reply' . $question->id);

        $this->assertSame(1, Inbox::count());
        $this->assertSame(Inbox::SUPPORT_OPEN, $question->fresh()->invitation_status);
        $page = $this->get(route('admin.support'))->assertSee('Tulis balasannya dulu.');
        $this->assertMatchesRegularExpression('/<dialog [^>]*data-reopen/', $page->getContent());
    }

    public function test_only_admins_read_and_answer_questions(): void
    {
        $user = $this->member();
        $this->ask($user);
        $id = Inbox::sole()->id;

        $this->assertNotSame(200, $this->actingAs($user)->get(route('admin.support'))->getStatusCode());
        $this->assertNotSame(200, $this->actingAs($user)->post(route('admin.support.reply', $id), ['reply' => 'halo'])->getStatusCode());
        $this->assertSame(1, Inbox::count());
        $this->assertSame(Inbox::SUPPORT_OPEN, Inbox::sole()->invitation_status);
    }

    public function test_only_questions_can_be_answered(): void
    {
        $user = $this->member();
        $billing = Inbox::create(['user_id' => $user->id, 'type' => 'billing', 'sender' => 'x', 'avatar' => 'x', 'avatar_bg' => 'x', 'subject' => 'x', 'content' => 'x']);

        $this->actingAs($this->admin())->post(route('admin.support.reply', $billing->id), ['reply' => 'halo'])->assertNotFound();
    }
}
