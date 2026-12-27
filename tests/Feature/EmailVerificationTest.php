<?php

namespace Tests\Feature;

use App\Models\Inbox;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceTransaction;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

/**
 * Email sign-ups are usable right away, but the welcome tokens, workspace invites and linking another
 * person's Google account wait for a verified email. Google sign-in only claims an existing account when
 * Google verified the address and is its authority (Gmail or Google Workspace).
 */
class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['logging.default' => 'null']);
    }

    protected function emailUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Siti Aminah',
            'email' => 'siti@gmail.com',
            'password' => Hash::make('kataSandi123'),
            'email_verified_at' => null,
        ], $attributes));
    }

    /** The user's personal workspace, created the way EnsureHasWorkspace does on the first dashboard visit. */
    protected function withWorkspace(User $user): Workspace
    {
        $this->actingAs($user)->get('/dashboard')->assertOk();

        return $user->fresh()->currentWorkspace;
    }

    protected function verifyUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);
    }

    protected function fakeGoogle(array $attributes, array $raw): void
    {
        $googleUser = (new SocialiteUser)->map(array_merge([
            'id' => 'google-siti',
            'nickname' => null,
            'name' => 'Siti Aminah',
            'email' => 'siti@gmail.com',
            'avatar' => 'https://lh3.googleusercontent.com/a/siti',
        ], $attributes))->setRaw($raw)->setToken('token');

        $provider = Mockery::mock(SocialiteProvider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    // ------------------------------------------------------------------
    // Verification email and link
    // ------------------------------------------------------------------

    public function test_sign_up_sends_an_indonesian_verification_email(): void
    {
        Notification::fake();

        $this->post('/daftar', [
            'name' => 'Siti Aminah',
            'email' => 'siti@contoh.com',
            'password' => 'kataSandi123',
            'password_confirmation' => 'kataSandi123',
        ])->assertRedirect('/dashboard');

        $user = User::where('email', 'siti@contoh.com')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user) {
            $mail = $notification->toMail($user);

            return $mail->subject === 'Verifikasi email akun Ideora-mu'
                && str_contains($mail->actionUrl, '/verifikasi-email/' . $user->id . '/');
        });
    }

    public function test_resend_sends_a_new_link_only_while_unverified(): void
    {
        Notification::fake();
        $unverified = $this->emailUser();
        $verified = $this->emailUser(['email' => 'budi@gmail.com', 'email_verified_at' => now()]);

        $this->actingAs($unverified)->from('/dashboard')->post('/verifikasi-email/kirim-ulang')
            ->assertRedirect('/dashboard')->assertSessionHas('success');
        Notification::assertSentTo($unverified, VerifyEmail::class);

        $this->actingAs($verified)->from('/dashboard')->post('/verifikasi-email/kirim-ulang')->assertRedirect('/dashboard');
        Notification::assertNotSentTo($verified, VerifyEmail::class);
    }

    public function test_a_tampered_or_foreign_verification_link_is_rejected(): void
    {
        $user = $this->emailUser();
        $other = $this->emailUser(['email' => 'lain@gmail.com']);

        $this->actingAs($user)->get('/verifikasi-email/' . $user->id . '/' . sha1($user->email))->assertForbidden();
        $this->actingAs($user)->get($this->verifyUrl($other))->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
    }

    public function test_a_signed_out_visitor_signs_in_first_and_then_lands_on_the_verification(): void
    {
        $user = $this->emailUser();
        $url = $this->verifyUrl($user);

        $this->get($url)->assertRedirect(route('login'));
        $this->post('/login', ['email' => 'siti@gmail.com', 'password' => 'kataSandi123'])->assertRedirect($url);
        $this->get($url)->assertRedirect('/dashboard');

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    // ------------------------------------------------------------------
    // Welcome tokens
    // ------------------------------------------------------------------

    public function test_a_google_sign_up_is_verified_and_gets_the_welcome_tokens_at_once(): void
    {
        $this->fakeGoogle(['id' => 'google-baru', 'email' => 'baru@gmail.com'], ['email_verified' => true]);

        $this->get('/auth/google/callback')->assertRedirect('/dashboard');
        $user = User::where('email', 'baru@gmail.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);

        $workspace = $this->withWorkspace($user);
        $this->assertSame(20, (int) $workspace->tokens_balance);
        $this->assertTrue((bool) $user->fresh()->has_received_bonus);
    }

    public function test_the_welcome_tokens_are_given_once_even_if_the_email_is_verified_again(): void
    {
        $user = $this->emailUser();
        $workspace = $this->withWorkspace($user);
        $this->assertSame(0, (int) $workspace->tokens_balance);

        event(new \Illuminate\Auth\Events\Verified($user->fresh()));
        event(new \Illuminate\Auth\Events\Verified($user->fresh()));

        $this->assertSame(20, (int) $workspace->fresh()->tokens_balance);
        $this->assertSame(1, WorkspaceTransaction::where('type', 'bonus')->count());
    }

    public function test_resetting_the_password_verifies_the_email_and_gives_the_welcome_tokens(): void
    {
        $user = $this->emailUser();
        $workspace = $this->withWorkspace($user);
        $token = Password::createToken($user->fresh());
        auth()->logout();

        $this->post('/reset-kata-sandi', [
            'token' => $token,
            'email' => 'siti@gmail.com',
            'password' => 'kataSandiBaru1',
            'password_confirmation' => 'kataSandiBaru1',
        ])->assertRedirect(route('login'));

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame(20, (int) $workspace->fresh()->tokens_balance);
    }

    // ------------------------------------------------------------------
    // Workspace invites need verified emails
    // ------------------------------------------------------------------

    public function test_an_unverified_account_cannot_be_invited(): void
    {
        $owner = $this->emailUser(['email' => 'owner@gmail.com', 'email_verified_at' => now()]);
        $this->withWorkspace($owner);
        $this->emailUser(['email' => 'cfo@contoh.com']);

        $this->actingAs($owner->fresh())->from('/dashboard')->post('/dashboard/workspaces/invite', ['email' => 'cfo@contoh.com'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error', "Pengguna dengan email 'cfo@contoh.com' belum memverifikasi emailnya, jadi belum bisa diundang.");
        $this->assertSame(0, Inbox::where('type', 'invitation')->count());
    }

    public function test_an_unverified_account_cannot_invite_or_accept_invites(): void
    {
        $unverified = $this->emailUser();
        $this->withWorkspace($unverified);
        $this->emailUser(['email' => 'teman@gmail.com', 'email_verified_at' => now()]);

        $this->actingAs($unverified->fresh())->from('/dashboard')->post('/dashboard/workspaces/invite', ['email' => 'teman@gmail.com'])
            ->assertSessionHas('error', 'Verifikasi emailmu dulu sebelum mengundang anggota. Link verifikasi ada di bagian atas dashboard.');

        // An invitation that reached the unverified account cannot be accepted (rejecting is fine)
        $owner = $this->emailUser(['email' => 'owner@gmail.com', 'email_verified_at' => now()]);
        $ownerWorkspace = $this->withWorkspace($owner);
        $invite = Inbox::create([
            'user_id' => $unverified->id,
            'type' => 'invitation',
            'sender' => 'Owner',
            'avatar' => 'O',
            'avatar_bg' => 'bg-amber-500/10',
            'subject' => 'Undangan',
            'content' => 'Undangan',
            'unread' => true,
            'workspace_id' => $ownerWorkspace->id,
            'invitation_status' => 'pending',
        ]);

        $this->actingAs($unverified->fresh())->from('/dashboard/inbox')->post("/dashboard/inbox/invitation/{$invite->id}/respond", ['response' => 'accepted'])
            ->assertSessionHas('error', 'Verifikasi emailmu dulu untuk bergabung ke workspace. Link verifikasi ada di bagian atas dashboard.');
        $this->assertFalse($unverified->fresh()->workspaces()->whereKey($ownerWorkspace->id)->exists());
        $this->assertSame('pending', $invite->fresh()->invitation_status);

        $this->actingAs($unverified->fresh())->from('/dashboard/inbox')->post("/dashboard/inbox/invitation/{$invite->id}/respond", ['response' => 'rejected'])
            ->assertSessionHas('success');
        $this->assertSame('rejected', $invite->fresh()->invitation_status);
    }

    public function test_an_invitation_can_only_be_answered_once(): void
    {
        $owner = $this->emailUser(['email' => 'owner@gmail.com', 'email_verified_at' => now()]);
        $workspace = $this->withWorkspace($owner);
        $friend = $this->emailUser(['email' => 'teman@gmail.com', 'email_verified_at' => now()]);
        $this->withWorkspace($friend);
        $invite = fn () => $this->actingAs($owner->fresh())->post('/dashboard/workspaces/invite', ['email' => 'teman@gmail.com'])->assertSessionHas('success');
        $answer = fn (Inbox $message, string $response) => $this->actingAs($friend->fresh())->from('/dashboard/inbox')->post("/dashboard/inbox/invitation/{$message->id}/respond", ['response' => $response]);
        $joined = fn () => $friend->fresh()->workspaces()->whereKey($workspace->id)->exists();

        $invite();
        $first = Inbox::where('type', 'invitation')->sole();
        $answer($first, 'accepted')->assertSessionHas('success');
        $this->assertTrue($joined());

        // Removed by the owner: the old invitation does not open the door again
        $this->actingAs($owner->fresh())->post("/dashboard/workspaces/kick/{$friend->id}")->assertSessionHas('success');
        $answer($first, 'accepted')->assertSessionHas('error');
        $this->assertFalse($joined());

        // A new invitation does; a rejected one stays rejected
        $invite();
        $second = Inbox::where('type', 'invitation')->latest('id')->first();
        $answer($second, 'rejected')->assertSessionHas('success');
        $answer($second, 'accepted')->assertSessionHas('error');
        $this->assertFalse($joined());
        $invite();
        $answer(Inbox::where('type', 'invitation')->latest('id')->first(), 'accepted')->assertSessionHas('success');
        $this->assertTrue($joined());
    }

    // ------------------------------------------------------------------
    // Google claims
    // ------------------------------------------------------------------

    public function test_google_sign_in_is_refused_when_google_has_not_verified_the_email(): void
    {
        $user = $this->emailUser();
        $this->fakeGoogle([], ['email_verified' => false]);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Email akun Google-mu belum diverifikasi oleh Google. Verifikasi dulu di Google, atau masuk dengan email.');

        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
        $this->assertNotNull($user->fresh()->password);
    }

    public function test_google_cannot_claim_an_existing_account_of_an_address_it_is_not_the_authority_for(): void
    {
        $user = $this->emailUser(['email' => 'siti@kantor.co.id']);
        $this->fakeGoogle(['email' => 'siti@kantor.co.id'], ['email_verified' => true]);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Email ini sudah terdaftar. Masuk dengan email dan kata sandi, lalu hubungkan Google di Pengaturan > Akun.');

        $this->assertGuest();
        $user->refresh();
        $this->assertNull($user->google_id);
        $this->assertNotNull($user->password);
        $this->assertNull($user->email_verified_at);
    }

    public function test_gmail_claims_an_unverified_account_removes_its_password_and_opens_the_akun_tab(): void
    {
        $user = $this->emailUser();
        $workspace = $this->withWorkspace($user);
        auth()->logout();
        $this->fakeGoogle([], ['email_verified' => true]);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect('/dashboard')->assertSessionHas('password_cleared', true);
        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertSame('google-siti', $user->google_id);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(20, (int) $workspace->fresh()->tokens_balance, 'Verifying through Google gives the welcome tokens');

        $this->get('/dashboard')
            ->assertSee('settingsModalOpen: true', false)
            ->assertSee("activeSettingsTab: 'account'", false)
            ->assertSee('Kata sandi lama akun ini dihapus');
    }

    public function test_an_unverified_account_can_only_link_the_google_account_of_its_own_email(): void
    {
        $user = $this->emailUser();
        $this->withWorkspace($user);

        $this->fakeGoogle(['id' => 'google-orang-lain', 'email' => 'orang.lain@gmail.com'], ['email_verified' => true]);
        $this->actingAs($user->fresh())->get('/auth/google/callback')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error', 'Verifikasi emailmu dulu, atau hubungkan akun Google dengan email yang sama (siti@gmail.com).');
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_linking_the_google_account_of_the_same_email_verifies_the_account(): void
    {
        $user = $this->emailUser();
        $workspace = $this->withWorkspace($user);
        $this->fakeGoogle([], ['email_verified' => true]);

        $this->actingAs($user->fresh())->get('/auth/google/callback')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('success', 'Akun Google berhasil dihubungkan. Sekarang kamu bisa masuk lewat Google.');

        $user->refresh();
        $this->assertSame('google-siti', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->password, 'The owner linked their own Google: the password stays');
        $this->assertSame(20, (int) $workspace->fresh()->tokens_balance);
    }

    public function test_a_failed_google_link_from_settings_returns_to_the_dashboard_with_a_message(): void
    {
        $user = $this->emailUser(['email_verified_at' => now()]);
        $this->withWorkspace($user);

        $provider = Mockery::mock(SocialiteProvider::class);
        $provider->shouldReceive('user')->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->actingAs($user->fresh())->get('/auth/google/callback')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error', 'Gagal menghubungkan akun Google. Coba lagi ya.');
    }

    // ------------------------------------------------------------------
    // Existing accounts and the throttle page
    // ------------------------------------------------------------------

    public function test_the_backfill_marks_accounts_created_before_email_sign_up_as_verified(): void
    {
        $legacy = $this->emailUser(['email' => 'lama@gmail.com', 'password' => null, 'github_id' => 'gh-1']);
        $this->assertNull($legacy->email_verified_at);

        $migration = require base_path('database/migrations/2026_10_18_000001_mark_existing_users_email_verified.php');
        $migration->up();

        $this->assertNotNull($legacy->fresh()->email_verified_at);
    }

    public function test_too_many_requests_show_an_indonesian_page(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['email' => 'x@contoh.com', 'password' => 'salah-salah']);
        }

        $this->post('/login', ['email' => 'x@contoh.com', 'password' => 'salah-salah'])
            ->assertStatus(429)
            ->assertSee('Tunggu sebentar ya')
            ->assertSee('Terlalu banyak percobaan dalam waktu singkat.');
    }
}
