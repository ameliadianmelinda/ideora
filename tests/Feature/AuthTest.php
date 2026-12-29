<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Sign-in system: email + password (Masuk, Daftar, Lupa & reset kata sandi), Google (Socialite is mocked,
 * nothing reaches Google) and Settings > Akun (create or change the password). GitHub sign-in is gone.
 *
 * The tests at the end ("Regressions") guard against real problems found in the first version of this
 * change; each docblock says what went wrong.
 */
class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected const EMAIL = 'budi@contoh.com';

    protected const PASSWORD = 'rahasia-123';

    protected const LOGIN_FAILED = 'Email atau kata sandi salah.';

    protected const RESET_LINK_STATUS = 'Kalau email itu terdaftar, tautan untuk membuat kata sandi baru sudah kami kirim. Cek kotak masuk atau folder spam ya.';

    protected const RESET_DONE_STATUS = 'Kata sandi baru sudah tersimpan. Silakan masuk.';

    protected const RESET_INVALID = 'Tautan ini tidak valid atau sudah kedaluwarsa. Minta tautan baru lewat "Lupa kata sandi".';

    protected function setUp(): void
    {
        parent::setUp();

        // Pages render without a Vite build, and nothing is written to storage/logs
        $this->withoutVite();
        config(['logging.default' => 'null']);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** An email + password account (verified by the factory unless overridden). */
    protected function passwordUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Budi Santoso',
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ], $attributes));
    }

    /** An account created with Google: it has no password. */
    protected function googleUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Gina Lestari',
            'email' => 'gina@gmail.com',
            'password' => null,
            'google_id' => 'google-gina',
            'avatar' => 'https://lh3.googleusercontent.com/a/gina',
        ], $attributes));
    }

    /**
     * Makes /auth/google/callback receive this Google account. $raw are the userinfo claims: by default
     * Google has verified the email and is its authority (a Google Workspace account of contoh.com).
     */
    protected function fakeGoogleAccount(array $attributes = [], array $raw = ['email_verified' => true, 'hd' => 'contoh.com']): SocialiteUser
    {
        $googleUser = (new SocialiteUser)->map(array_merge([
            'id' => 'google-123',
            'nickname' => null,
            'name' => 'Budi Santoso',
            'email' => self::EMAIL,
            'avatar' => 'https://lh3.googleusercontent.com/a/budi',
        ], $attributes))->setRaw($raw)->setToken('google-access-token');

        $provider = Mockery::mock(SocialiteProvider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        return $googleUser;
    }

    /** A stored session of another browser or device that is signed in as $user (database session driver). */
    protected function storeOtherSession(User $user, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '203.0.113.7',
            'user_agent' => 'Browser lain',
            'payload' => base64_encode(serialize(['_token' => 'token-sesi-lain'])),
            'last_activity' => time(),
        ]);
    }

    protected function recallerCookie(): string
    {
        return Auth::guard('web')->getRecallerName();
    }

    protected function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Siti Aminah',
            'email' => 'siti@contoh.com',
            'password' => 'kataSandi123',
            'password_confirmation' => 'kataSandi123',
        ], $overrides);
    }

    // ------------------------------------------------------------------
    // 1. Pages
    // ------------------------------------------------------------------

    public function test_login_page_shows_the_email_form_and_google_button_without_github(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('<title>Masuk - ideora</title>', false);
        $response->assertSee("tab: 'login'", false);
        $response->assertSee('action="' . route('login.store') . '"', false);
        $response->assertSee('id="login-email"', false);
        $response->assertSee('name="email"', false);
        $response->assertSee('type="email"', false);
        $response->assertSee('name="password"', false);
        $response->assertSee('name="remember"', false);
        $response->assertSee('href="' . route('password.request') . '"', false);
        $response->assertSee('href="' . url('/auth/google/redirect') . '"', false);
        $response->assertSee('Lanjutkan dengan Google');
        $this->assertStringNotContainsStringIgnoringCase('github', $response->getContent());
    }

    public function test_daftar_page_opens_the_sign_up_tab_with_email_and_google_options_without_github(): void
    {
        $response = $this->get('/daftar');

        $response->assertOk();
        $response->assertSee('<title>Daftar - ideora</title>', false);
        $response->assertSee("tab: 'register'", false);
        $response->assertSee('action="' . route('register.store') . '"', false);
        $response->assertSee('id="register-name"', false);
        $response->assertSee('id="register-email"', false);
        $response->assertSee('name="password_confirmation"', false);
        // Masuk is the other tab of the same page
        $response->assertSee('action="' . route('login.store') . '"', false);
        $response->assertSee('href="' . url('/auth/google/redirect') . '"', false);
        $response->assertSee('Lanjutkan dengan Google');
        $this->assertStringNotContainsStringIgnoringCase('github', $response->getContent());
    }

    public function test_github_sign_in_no_longer_exists(): void
    {
        $this->get('/auth/github/redirect')->assertNotFound();
        $this->get('/auth/github/callback')->assertNotFound();
        $this->get('/auth/facebook/redirect')->assertNotFound();
        $this->assertNull(config('services.github'));
    }

    public function test_google_button_redirects_to_google_through_socialite(): void
    {
        $provider = Mockery::mock(SocialiteProvider::class);
        $provider->shouldReceive('redirect')->twice()->andReturn(redirect()->away('https://accounts.google.com/o/oauth2/auth?client_id=tes'));
        Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);

        $this->get('/auth/google/redirect')->assertRedirect('https://accounts.google.com/o/oauth2/auth?client_id=tes');

        // Signed in (Settings > Akun > Hubungkan) the same route starts linking
        $this->actingAs($this->passwordUser())->get('/auth/google/redirect')
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth?client_id=tes');
    }

    public function test_landing_page_sign_up_and_sign_in_links_use_the_new_pages(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('href="' . route('register') . '"', false);
        $response->assertSee('href="' . route('login') . '"', false);
        $response->assertDontSee('/auth/github', false);
    }

    // ------------------------------------------------------------------
    // 2. Masuk (email + password)
    // ------------------------------------------------------------------

    public function test_user_signs_in_with_email_and_password(): void
    {
        $user = $this->passwordUser();

        $response = $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);

        $response->assertRedirect('/dashboard');
        $response->assertSessionHasNoErrors();
        $response->assertCookieMissing($this->recallerCookie());
        $this->assertAuthenticatedAs($user);
    }

    public function test_sign_in_email_is_case_insensitive(): void
    {
        $user = $this->passwordUser(); // stored in lowercase

        $response = $this->post('/login', ['email' => '  Budi@Contoh.COM ', 'password' => self::PASSWORD]);

        $response->assertRedirect('/dashboard');
        $response->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_gets_the_generic_error_in_the_default_bag(): void
    {
        $this->passwordUser();

        $response = $this->from('/login')->post('/login', ['email' => self::EMAIL, 'password' => 'bukan-sandinya']);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors(['email' => self::LOGIN_FAILED]);
        $this->assertFalse(session('errors')->getBag('register')->any());
        $response->assertSessionHasInput('email', self::EMAIL);
        $this->assertArrayNotHasKey('password', session('_old_input', []), 'The password is never flashed back');
        $this->assertGuest();

        // The Masuk tab shows the error and keeps the typed email
        $page = $this->get('/login');
        $page->assertSee(self::LOGIN_FAILED);
        $page->assertSee('value="' . self::EMAIL . '"', false);
        $page->assertSee("tab: 'login'", false);
    }

    public function test_typed_email_is_escaped_when_the_form_comes_back(): void
    {
        $this->from('/login')->post('/login', ['email' => '"><script>alert(1)</script>', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => 'Format email belum benar.']);

        $page = $this->get('/login');
        $page->assertOk();
        $page->assertDontSee('<script>alert(1)</script>', false);
        $page->assertSee('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', false);
    }

    public function test_guest_is_sent_to_login_and_then_back_to_the_page_they_wanted(): void
    {
        $user = $this->passwordUser();

        $this->get('/dashboard/pricing')->assertRedirect(route('login'));
        $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertRedirect('/dashboard/pricing');
        $this->assertAuthenticatedAs($user);
    }

    public function test_unknown_email_gets_the_same_generic_error(): void
    {
        $this->passwordUser();

        $this->from('/login')->post('/login', ['email' => 'tidak.ada@contoh.com', 'password' => self::PASSWORD])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => self::LOGIN_FAILED]);

        $this->assertGuest();
    }

    public function test_google_only_account_cannot_sign_in_with_a_password(): void
    {
        $this->googleUser();

        $response = $this->from('/login')->post('/login', ['email' => 'gina@gmail.com', 'password' => 'tebak-tebakan-1']);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors(['email' => self::LOGIN_FAILED]);
        $this->assertGuest();
    }

    public function test_missing_fields_get_indonesian_messages(): void
    {
        $this->from('/login')->post('/login', ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email' => 'Email wajib diisi.', 'password' => 'Kata sandi wajib diisi.']);

        $this->from('/login')->post('/login', ['email' => 'bukan-email', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => 'Format email belum benar.']);

        $this->assertGuest();
    }

    public function test_sixth_attempt_is_locked_even_with_the_right_password(): void
    {
        $this->passwordUser();

        for ($i = 1; $i <= 5; $i++) {
            $this->from('/login')->post('/login', ['email' => self::EMAIL, 'password' => "salah-{$i}-xx"])
                ->assertSessionHasErrors(['email' => self::LOGIN_FAILED]);
        }

        $response = $this->from('/login')->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('email'));
        $this->assertGuest();

        // The lock is per email: another account on the same network can still sign in
        $other = $this->passwordUser(['email' => 'siti@contoh.com']);
        $this->post('/login', ['email' => 'siti@contoh.com', 'password' => self::PASSWORD])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($other);
    }

    public function test_successful_sign_in_resets_the_failed_attempts(): void
    {
        $user = $this->passwordUser();

        for ($i = 1; $i <= 4; $i++) {
            $this->from('/login')->post('/login', ['email' => self::EMAIL, 'password' => "salah-{$i}-xx"]);
        }
        $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertRedirect('/dashboard');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        // Without the reset, this would be the 5th failure and the next sign-in would be locked
        $this->from('/login')->post('/login', ['email' => self::EMAIL, 'password' => 'salah-lagi-xx']);
        $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_remember_me_sets_the_remember_cookie(): void
    {
        $user = $this->passwordUser();

        $response = $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD, 'remember' => '1']);

        $response->assertRedirect('/dashboard');
        $response->assertCookie($this->recallerCookie());
        $this->assertStringStartsWith(
            $user->id . '|' . $user->fresh()->remember_token . '|',
            $response->getCookie($this->recallerCookie())->getValue()
        );
        $this->assertAuthenticatedAs($user);
    }

    // ------------------------------------------------------------------
    // 3. Daftar
    // ------------------------------------------------------------------

    public function test_sign_up_creates_a_hashed_password_account_and_the_welcome_tokens_wait_for_email_verification(): void
    {
        Event::fake([Registered::class]);

        $response = $this->post('/daftar', $this->registration([
            'name' => '  Siti Aminah  ',
            'email' => ' Siti.Aminah@Contoh.COM ',
        ]));

        $response->assertRedirect('/dashboard');
        $response->assertSessionHasNoErrors();

        $user = User::where('email', 'siti.aminah@contoh.com')->first();
        $this->assertNotNull($user, 'The email is stored in lowercase');
        $this->assertSame(1, User::count());
        $this->assertSame('Siti Aminah', $user->name);
        $this->assertNotSame('kataSandi123', $user->password);
        $this->assertTrue(Hash::isHashed($user->password));
        $this->assertTrue(Hash::check('kataSandi123', $user->password));
        $this->assertDatabaseMissing('users', ['password' => 'kataSandi123']);
        $this->assertNull($user->google_id);
        $this->assertNull($user->email_verified_at, 'Email sign-up does not verify the address');
        $this->assertAuthenticatedAs($user);
        Event::assertDispatched(Registered::class, fn (Registered $event) => $event->user->is($user));

        // First dashboard visit: EnsureHasWorkspace creates the personal workspace, still without the
        // welcome tokens because the email is not verified yet (no farming with throwaway addresses)
        $this->assertSame(0, Workspace::count());
        $this->get('/dashboard')->assertOk()->assertSee('Verifikasi email');

        $user->refresh();
        $workspace = $user->currentWorkspace;
        $this->assertNotNull($workspace);
        $this->assertSame(1, Workspace::count());
        $this->assertSame('Personal Workspace', $workspace->name);
        $this->assertSame(0, (int) $workspace->tokens_balance);
        $this->assertSame($user->id, $workspace->owner_id);
        $this->assertSame('owner', $user->workspaces()->firstOrFail()->pivot->role);
        $this->assertFalse((bool) $user->has_received_bonus);

        // Opening the verification link verifies the email and gives the 20 tokens, once
        $verifyUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);
        $this->get($verifyUrl)->assertRedirect('/dashboard');
        $this->get($verifyUrl)->assertRedirect('/dashboard');

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue((bool) $user->has_received_bonus);
        $this->assertSame(20, (int) $workspace->fresh()->tokens_balance);
        $this->assertDatabaseHas('workspace_transactions', ['workspace_id' => $workspace->id, 'type' => 'bonus', 'amount' => 20]);
        $this->assertSame(1, \App\Models\WorkspaceTransaction::where('type', 'bonus')->count());
        $this->get('/dashboard')->assertOk()->assertDontSee('Kirim ulang link');
    }

    public function test_sign_up_with_a_registered_email_fails_in_the_register_bag(): void
    {
        $this->passwordUser();

        $response = $this->from('/daftar')->post('/daftar', $this->registration(['name' => 'Budi Lain', 'email' => 'BUDI@contoh.com']));

        $response->assertRedirect('/daftar');
        $response->assertSessionHasErrorsIn('register', [
            'email' => 'Email ini sudah terdaftar. Silakan masuk, atau pakai "Lupa kata sandi" jika lupa.',
        ]);
        $this->assertFalse(session('errors')->getBag('default')->any(), 'Sign-up errors must not land in the Masuk (default) bag');
        $this->assertSame(1, User::count());
        $this->assertGuest();

        // Even at /login the page opens on the Daftar tab, which shows the error
        $page = $this->get('/login');
        $page->assertSee("tab: 'register'", false);
        $page->assertSee('<title>Daftar - ideora</title>', false);
        $page->assertSee('Email ini sudah terdaftar.');
    }

    public function test_sign_up_password_confirmation_must_match(): void
    {
        $response = $this->from('/daftar')->post('/daftar', $this->registration(['password_confirmation' => 'kataSandi124']));

        $response->assertRedirect('/daftar');
        $response->assertSessionHasErrorsIn('register', ['password' => 'Ulangi kata sandi belum sama.']);
        $this->assertSame(0, User::count());
        $this->assertGuest();
    }

    public function test_sign_up_password_needs_at_least_8_characters(): void
    {
        $response = $this->from('/daftar')->post('/daftar', $this->registration([
            'password' => 'abc1234',
            'password_confirmation' => 'abc1234',
        ]));

        $response->assertRedirect('/daftar');
        $response->assertSessionHasErrorsIn('register', ['password' => 'Kata sandi minimal 8 karakter.']);
        $this->assertSame(0, User::count());
        $this->assertGuest();

        // 8 characters is enough
        $this->post('/daftar', $this->registration(['password' => 'abc12345', 'password_confirmation' => 'abc12345']))
            ->assertRedirect('/dashboard');
        $this->assertSame(1, User::count());
    }

    public function test_sign_up_requires_name_and_a_valid_email(): void
    {
        $this->from('/daftar')->post('/daftar', $this->registration(['name' => '   ', 'email' => 'bukan-email']))
            ->assertSessionHasErrorsIn('register', ['name' => 'Nama wajib diisi.', 'email' => 'Format email belum benar.']);

        $this->assertSame(0, User::count());
    }

    // ------------------------------------------------------------------
    // 4. Signed-in users skip the sign-in pages
    // ------------------------------------------------------------------

    public function test_signed_in_users_are_sent_from_the_sign_in_pages_to_the_dashboard(): void
    {
        $user = $this->passwordUser();

        $this->actingAs($user)->get('/login')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/daftar')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/lupa-kata-sandi')->assertRedirect('/dashboard');
        $this->actingAs($user)->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertRedirect('/dashboard');
        $this->actingAs($user)->post('/daftar', $this->registration())->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/reset-kata-sandi/token-apa-saja?email=' . rawurlencode(self::EMAIL))->assertRedirect('/dashboard');
        $this->assertSame(1, User::count());
    }

    // ------------------------------------------------------------------
    // 5. Lupa kata sandi
    // ------------------------------------------------------------------

    public function test_forgot_password_sends_the_reset_link_to_a_registered_email(): void
    {
        Notification::fake();
        $user = $this->passwordUser();

        $response = $this->from('/lupa-kata-sandi')->post('/lupa-kata-sandi', ['email' => ' Budi@Contoh.com ']);

        $response->assertRedirect('/lupa-kata-sandi');
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status', self::RESET_LINK_STATUS);
        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertCount(1);

        $this->get('/lupa-kata-sandi')->assertOk()->assertSee(self::RESET_LINK_STATUS);
    }

    public function test_forgot_password_answers_the_same_for_an_unknown_email_and_sends_nothing(): void
    {
        Notification::fake();
        $user = $this->passwordUser();

        $unknown = $this->from('/lupa-kata-sandi')->post('/lupa-kata-sandi', ['email' => 'tidak.ada@contoh.com']);

        $unknown->assertRedirect('/lupa-kata-sandi');
        $unknown->assertSessionHasNoErrors();
        $unknown->assertSessionHas('status', self::RESET_LINK_STATUS);
        $unknownStatus = session('status');
        Notification::assertNothingSent();

        $this->from('/lupa-kata-sandi')->post('/lupa-kata-sandi', ['email' => self::EMAIL]);
        $this->assertSame($unknownStatus, session('status'), 'Registered and unknown emails get exactly the same answer');
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_a_second_reset_request_within_a_minute_answers_the_same_without_a_second_email(): void
    {
        Notification::fake();
        $user = $this->passwordUser();

        $this->from('/lupa-kata-sandi')->post('/lupa-kata-sandi', ['email' => self::EMAIL]);
        $response = $this->from('/lupa-kata-sandi')->post('/lupa-kata-sandi', ['email' => self::EMAIL]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status', self::RESET_LINK_STATUS);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_someone_who_signed_up_with_email_can_reset_the_password_from_the_emailed_link(): void
    {
        Notification::fake();

        $this->post('/daftar', [
            'name' => 'Siti', 'email' => 'siti@contoh.com',
            'password' => 'sandiLama123', 'password_confirmation' => 'sandiLama123',
        ])->assertRedirect('/dashboard');
        $this->post('/logout');
        $this->assertGuest();

        $user = User::where('email', 'siti@contoh.com')->firstOrFail();
        $this->post('/lupa-kata-sandi', ['email' => 'siti@contoh.com'])->assertSessionHas('status');

        $link = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, &$link) {
            $link = $notification->toMail($user)->actionUrl;

            return true;
        });

        $this->get($link)->assertOk();
        $this->post('/reset-kata-sandi', [
            'token' => basename(parse_url($link, PHP_URL_PATH)), 'email' => 'siti@contoh.com',
            'password' => 'sandiBaru456', 'password_confirmation' => 'sandiBaru456',
        ])->assertRedirect('/login');

        $this->post('/login', ['email' => 'siti@contoh.com', 'password' => 'sandiLama123'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'siti@contoh.com', 'password' => 'sandiBaru456'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_mail_server_that_refuses_does_not_break_reset_sign_up_or_resend(): void
    {
        \Illuminate\Support\Facades\Mail::extend('refuses', fn () => new class extends \Symfony\Component\Mailer\Transport\AbstractTransport
        {
            protected function doSend(\Symfony\Component\Mailer\SentMessage $message): void
            {
                throw new \Symfony\Component\Mailer\Exception\TransportException('535 Username and Password not accepted');
            }

            public function __toString(): string
            {
                return 'refuses';
            }
        });
        config(['mail.default' => 'refuses', 'mail.mailers.refuses' => ['transport' => 'refuses']]);

        // Reset: says that it failed, and the next try does not have to wait
        $user = $this->passwordUser();
        $this->from('/lupa-kata-sandi')->post('/lupa-kata-sandi', ['email' => self::EMAIL])
            ->assertRedirect('/lupa-kata-sandi')->assertSessionHasErrors('email')->assertSessionMissing('status');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => self::EMAIL]);
        $this->get('/lupa-kata-sandi')->assertSee('Email belum bisa dikirim');

        // Sign-up: the account is made and signed in, the link can be sent again later
        $this->post('/daftar', [
            'name' => 'Siti', 'email' => 'siti@contoh.com',
            'password' => 'kataSandi123', 'password_confirmation' => 'kataSandi123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs(User::where('email', 'siti@contoh.com')->firstOrFail());
        $this->from('/dashboard')->post('/verifikasi-email/kirim-ulang')->assertRedirect('/dashboard')->assertSessionHas('error');
    }

    public function test_reset_link_carries_the_theme_of_the_page_that_asked_for_it(): void
    {
        foreach (['light' => 'light', 'dark' => 'dark', 'pink"><script>' => null] as $sent => $expected) {
            Notification::fake();
            \Illuminate\Support\Facades\DB::table('password_reset_tokens')->delete();
            $user = User::where('email', self::EMAIL)->first() ?? $this->passwordUser();
            $this->post('/lupa-kata-sandi', ['email' => self::EMAIL, 'theme' => $sent]);

            Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, $expected) {
                parse_str(parse_url($notification->toMail($user)->actionUrl, PHP_URL_QUERY), $query);

                return ($query['theme'] ?? null) === $expected && $query['email'] === self::EMAIL;
            });
        }
    }

    public function test_reset_email_is_in_indonesian_and_links_to_reset_kata_sandi(): void
    {
        Notification::fake();
        $user = $this->passwordUser();

        $this->post('/lupa-kata-sandi', ['email' => self::EMAIL]);

        $sent = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$sent) {
            $sent = $notification;

            return true;
        });

        $mail = $sent->toMail($user);

        $this->assertSame('Buat kata sandi baru untuk Ideora', $mail->subject);
        $this->assertSame('Halo!', $mail->greeting);
        $this->assertSame('Buat kata sandi baru', $mail->actionText);
        $this->assertStringStartsWith(url('/reset-kata-sandi/' . $sent->token), $mail->actionUrl);
        $this->assertStringContainsString('/reset-kata-sandi/' . $sent->token . '?', $mail->actionUrl);
        $this->assertStringContainsString('email=' . rawurlencode(self::EMAIL), $mail->actionUrl);
        $this->assertContains('Kami menerima permintaan untuk membuat kata sandi baru untuk akun Ideora-mu.', $mail->introLines);
        $this->assertContains('Link ini berlaku 60 menit.', $mail->outroLines);
        $this->assertSame('Salam, Tim Ideora', $mail->salutation);
        $this->assertTrue(Password::broker()->tokenExists($user, $sent->token));

        // Ideora's own design, without images or the Laravel name of the default template
        $html = (string) $mail->render();
        $this->assertStringContainsString('href="' . e($mail->actionUrl) . '"', $html);
        $this->assertStringNotContainsString('<img', $html, 'Gmail shows a blocked image as an empty box');
        $this->assertStringNotContainsStringIgnoringCase('laravel', strip_tags($html));

        // The link opens the reset form with the token and the email filled in
        $page = $this->get($mail->actionUrl);
        $page->assertOk();
        $page->assertSee('<title>Buat kata sandi baru - ideora</title>', false);
        $page->assertSee('action="' . route('password.update') . '"', false);
        $page->assertSee('name="token" value="' . $sent->token . '"', false);
        $page->assertSee('value="' . self::EMAIL . '"', false);
    }

    // ------------------------------------------------------------------
    // 6. Reset kata sandi
    // ------------------------------------------------------------------

    public function test_valid_reset_link_sets_the_new_password_and_verifies_the_email(): void
    {
        Event::fake([PasswordReset::class]);
        $user = $this->passwordUser(['email_verified_at' => null, 'remember_token' => 'token-ingat-lama']);
        $token = Password::createToken($user);

        $response = $this->post('/reset-kata-sandi', [
            'token' => $token,
            'email' => 'Budi@Contoh.com',
            'password' => 'kataSandiBaru1',
            'password_confirmation' => 'kataSandiBaru1',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status', self::RESET_DONE_STATUS);
        $this->assertGuest();

        $user->refresh();
        $this->assertTrue(Hash::check('kataSandiBaru1', $user->password));
        $this->assertFalse(Hash::check(self::PASSWORD, $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotSame('token-ingat-lama', $user->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => self::EMAIL]);
        Event::assertDispatched(PasswordReset::class, fn (PasswordReset $event) => $event->user->is($user));

        // The login page shows the status, and the new password works
        $this->get('/login')->assertSee(self::RESET_DONE_STATUS);
        $this->post('/login', ['email' => self::EMAIL, 'password' => 'kataSandiBaru1'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_reset_token_is_rejected_and_keeps_the_password(): void
    {
        $user = $this->passwordUser();
        Password::createToken($user);
        $form = url('/reset-kata-sandi/token-palsu') . '?email=' . rawurlencode(self::EMAIL);

        $response = $this->from($form)->post('/reset-kata-sandi', [
            'token' => 'token-palsu',
            'email' => self::EMAIL,
            'password' => 'kataSandiBaru1',
            'password_confirmation' => 'kataSandiBaru1',
        ]);

        $response->assertRedirect($form);
        $response->assertSessionHasErrors(['email' => self::RESET_INVALID]);
        $response->assertSessionMissing('status');
        $response->assertSessionHasInput('email', self::EMAIL);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
        $this->assertGuest();
    }

    public function test_reset_link_cannot_be_used_twice_or_after_it_expires(): void
    {
        $user = $this->passwordUser();
        $resetWith = fn (string $token, string $password) => $this->post('/reset-kata-sandi', [
            'token' => $token,
            'email' => self::EMAIL,
            'password' => $password,
            'password_confirmation' => $password,
        ]);

        $token = Password::createToken($user);
        $resetWith($token, 'kataSandiBaru1')->assertRedirect(route('login'));
        $resetWith($token, 'kataSandiBaru2')->assertSessionHasErrors(['email' => self::RESET_INVALID]);
        $this->assertTrue(Hash::check('kataSandiBaru1', $user->fresh()->password));

        $expiring = Password::createToken($user->fresh());
        $this->travel(61)->minutes();
        $resetWith($expiring, 'kataSandiBaru3')->assertSessionHasErrors(['email' => self::RESET_INVALID]);
        $this->assertTrue(Hash::check('kataSandiBaru1', $user->fresh()->password));
    }

    public function test_reset_password_needs_a_confirmed_password_of_8_characters(): void
    {
        $user = $this->passwordUser();
        $token = Password::createToken($user);

        $this->post('/reset-kata-sandi', ['token' => $token, 'email' => self::EMAIL, 'password' => 'pendek1', 'password_confirmation' => 'pendek1'])
            ->assertSessionHasErrors(['password' => 'Kata sandi minimal 8 karakter.']);
        $this->post('/reset-kata-sandi', ['token' => $token, 'email' => self::EMAIL, 'password' => 'kataSandiBaru1', 'password_confirmation' => 'kataSandiBeda1'])
            ->assertSessionHasErrors(['password' => 'Ulangi kata sandi belum sama.']);

        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
        $this->assertTrue(Password::broker()->tokenExists($user, $token), 'A failed attempt keeps the link usable');
    }

    public function test_google_account_creates_a_password_through_the_reset_link_and_can_then_sign_in_with_email(): void
    {
        Notification::fake();
        $user = $this->googleUser();

        $this->from('/lupa-kata-sandi')->post('/lupa-kata-sandi', ['email' => 'gina@gmail.com'])
            ->assertSessionHas('status', self::RESET_LINK_STATUS);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->post('/reset-kata-sandi', [
            'token' => $token,
            'email' => 'gina@gmail.com',
            'password' => 'kataSandiGina1',
            'password_confirmation' => 'kataSandiGina1',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertSame('google-gina', $user->google_id);
        $this->assertTrue(Hash::check('kataSandiGina1', $user->password));

        $this->post('/login', ['email' => 'gina@gmail.com', 'password' => 'kataSandiGina1'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    // ------------------------------------------------------------------
    // 7. Google
    // ------------------------------------------------------------------

    public function test_new_google_account_is_created_verified_and_signed_in(): void
    {
        $this->fakeGoogleAccount([
            'id' => 'google-baru',
            'name' => 'Pengguna Baru',
            'email' => 'Pengguna.Baru@Gmail.com',
            'avatar' => 'https://lh3.googleusercontent.com/a/baru',
        ]);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect('/dashboard');
        $response->assertSessionMissing('success');
        $response->assertCookie($this->recallerCookie());

        $user = User::where('email', 'pengguna.baru@gmail.com')->first();
        $this->assertNotNull($user, 'The Google email is stored in lowercase');
        $this->assertSame(1, User::count());
        $this->assertSame('google-baru', $user->google_id);
        $this->assertSame('Pengguna Baru', $user->name);
        $this->assertSame('https://lh3.googleusercontent.com/a/baru', $user->avatar);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
    }

    public function test_google_name_falls_back_when_google_sends_none(): void
    {
        $this->fakeGoogleAccount(['id' => 'google-tanpa-nama', 'name' => null, 'nickname' => null, 'email' => 'anonim@gmail.com']);

        $this->get('/auth/google/callback')->assertRedirect('/dashboard');

        $this->assertSame('Pengguna Google', User::where('email', 'anonim@gmail.com')->value('name'));
    }

    public function test_returning_google_user_is_found_by_google_id_and_gets_the_new_avatar(): void
    {
        $user = $this->googleUser();
        $this->fakeGoogleAccount([
            'id' => 'google-gina',
            'name' => 'Gina Lestari',
            'email' => 'gina@gmail.com',
            'avatar' => 'https://lh3.googleusercontent.com/a/gina-baru',
        ]);

        $this->get('/auth/google/callback')->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
        $this->assertSame('https://lh3.googleusercontent.com/a/gina-baru', $user->fresh()->avatar);
    }

    public function test_google_takes_over_an_unverified_email_account_and_removes_its_password(): void
    {
        // As in .env: sessions live in the `sessions` table, so other devices' sessions can be ended
        config(['session.driver' => 'database']);
        $user = $this->passwordUser(['email_verified_at' => null, 'remember_token' => 'token-ingat-lama']);
        $this->storeOtherSession($user, 'sesi-perangkat-lain');
        $this->fakeGoogleAccount(['id' => 'google-budi', 'email' => 'Budi@Contoh.com']);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('success', fn ($message) => is_string($message) && str_contains($message, 'kata sandi lama dihapus'));
        $this->assertSame(1, User::count());

        $user->refresh();
        $this->assertSame('google-budi', $user->google_id);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotSame('token-ingat-lama', $user->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-perangkat-lain']);
        $this->assertAuthenticatedAs($user);

        // The dashboard tells the user why the password is gone
        $this->get('/dashboard')->assertOk()->assertSee('Demi keamanan, kata sandi lama dihapus.');

        // The removed password no longer signs in
        $this->post('/logout');
        $this->from('/login')->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => self::LOGIN_FAILED]);
        $this->assertGuest();
    }

    public function test_google_links_to_a_verified_email_account_and_keeps_its_password(): void
    {
        $user = $this->passwordUser(['remember_token' => 'token-ingat-lama']);
        $this->fakeGoogleAccount(['id' => 'google-budi']);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect('/dashboard');
        $response->assertSessionMissing('success');
        $this->assertSame(1, User::count());

        $user->refresh();
        $this->assertSame('google-budi', $user->google_id);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertSame('token-ingat-lama', $user->remember_token);
        $this->assertAuthenticatedAs($user);
    }

    public function test_unverified_account_without_a_password_is_linked_and_verified(): void
    {
        // e.g. an account made with the old GitHub sign-in
        $user = User::factory()->unverified()->create(['email' => self::EMAIL, 'password' => null, 'github_id' => 'github-lama']);
        $this->fakeGoogleAccount(['id' => 'google-budi']);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect('/dashboard');
        $response->assertSessionMissing('success');
        $user->refresh();
        $this->assertSame('google-budi', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
    }

    public function test_signed_in_user_can_link_google_from_settings(): void
    {
        $user = $this->passwordUser(['avatar' => null]);
        $this->fakeGoogleAccount(['id' => 'google-budi', 'email' => 'budi.pribadi@gmail.com']);

        $response = $this->actingAs($user)->get('/auth/google/callback');

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('success', 'Akun Google berhasil dihubungkan. Sekarang kamu bisa masuk lewat Google.');
        $this->assertSame(1, User::count());

        $user->refresh();
        $this->assertSame('google-budi', $user->google_id);
        $this->assertSame(self::EMAIL, $user->email);
        $this->assertSame('https://lh3.googleusercontent.com/a/budi', $user->avatar);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_linking_a_google_account_used_by_another_user_is_rejected(): void
    {
        $other = $this->googleUser(['google_id' => 'google-dipakai']);
        $user = $this->passwordUser();
        $this->fakeGoogleAccount(['id' => 'google-dipakai', 'email' => 'gina@gmail.com']);

        $response = $this->actingAs($user)->get('/auth/google/callback');

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('error', 'Akun Google ini sudah terhubung ke akun lain.');
        $response->assertSessionMissing('success');
        $this->assertNull($user->fresh()->google_id);
        $this->assertSame('google-dipakai', $other->fresh()->google_id);
        $this->assertAuthenticatedAs($user);
    }

    public function test_failed_google_sign_in_returns_to_the_login_page_with_a_message(): void
    {
        $provider = Mockery::mock(SocialiteProvider::class);
        $provider->shouldReceive('user')->andThrow(new InvalidStateException('state tidak cocok'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error', 'Masuk dengan Google gagal. Coba lagi, atau masuk dengan email.');
        $this->assertSame(0, User::count());
        $this->assertGuest();

        $this->get('/login')->assertSee('Masuk dengan Google gagal. Coba lagi, atau masuk dengan email.');
    }

    public function test_google_account_without_an_email_is_refused(): void
    {
        $this->fakeGoogleAccount(['email' => null]);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error', 'Email akun Google-mu tidak bisa dibaca. Coba akun lain, atau masuk dengan email.');
        $this->assertSame(0, User::count());
        $this->assertGuest();
    }

    // ------------------------------------------------------------------
    // 8. Settings > Akun: create or change the password
    // ------------------------------------------------------------------

    public function test_google_account_creates_a_password_in_settings_without_a_current_password(): void
    {
        $user = $this->googleUser();

        $response = $this->actingAs($user)->from('/dashboard')->put('/dashboard/profile/password', [
            'password' => 'kataSandiBaru1',
            'password_confirmation' => 'kataSandiBaru1',
        ]);

        $response->assertRedirect('/dashboard');
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', 'Kata sandi dibuat. Sekarang kamu juga bisa masuk dengan email.');

        $user->refresh();
        $this->assertTrue(Hash::check('kataSandiBaru1', $user->password));
        $this->assertSame('google-gina', $user->google_id);
        $this->assertNotNull($user->current_workspace_id, 'The request went through EnsureHasWorkspace');

        // Back on the dashboard: the toast confirms it and Akun now offers "Ubah kata sandi"
        $page = $this->get('/dashboard');
        $page->assertOk();
        $page->assertSee('Kata sandi dibuat. Sekarang kamu juga bisa masuk dengan email.');
        $page->assertSee('Ubah kata sandi');
        $page->assertDontSee('name="current_password"', false);

        // The account can now also sign in with email + password
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => 'gina@gmail.com', 'password' => 'kataSandiBaru1'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_changing_the_password_needs_a_matching_confirmation(): void
    {
        $user = $this->passwordUser();
        $change = fn (string $password, string $confirmation) => $this->actingAs($user)->from('/dashboard')
            ->put('/dashboard/profile/password', ['password' => $password, 'password_confirmation' => $confirmation]);

        $change('kataSandiBaru1', 'kataSandiLain1')->assertRedirect('/dashboard')
            ->assertSessionHasErrorsIn('password', ['password' => 'Kata sandi baru dan konfirmasi tidak sama. Coba ketik ulang.']);
        $this->assertFalse(session('errors')->getBag('default')->any());
        $change('pendek', 'pendek')->assertSessionHasErrorsIn('password', ['password' => 'Kata sandi baru minimal 8 karakter.']);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));

        $ok = $change('kataSandiBaru1', 'kataSandiBaru1');
        $ok->assertRedirect('/dashboard');
        $ok->assertSessionHasNoErrors();
        $ok->assertSessionHas('success', fn ($message) => is_string($message) && str_starts_with($message, 'Kata sandi berhasil diperbarui.'));
        $this->assertTrue(Hash::check('kataSandiBaru1', $user->fresh()->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_changing_the_password_in_settings_signs_out_the_other_devices(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->passwordUser(['remember_token' => 'token-ingat-lama']);
        $this->storeOtherSession($user, 'sesi-perangkat-lain');

        $response = $this->actingAs($user)->from('/dashboard')->put('/dashboard/profile/password', [
            'password' => 'kataSandiBaru1',
            'password_confirmation' => 'kataSandiBaru1',
        ]);

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('success', fn ($message) => is_string($message) && str_contains($message, 'Perangkat lain yang masih masuk sudah dikeluarkan.'));
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-perangkat-lain']);
        $this->assertNotSame('token-ingat-lama', $user->fresh()->remember_token);

        // This device stays signed in: its own session row is kept
        $this->assertTrue(DB::table('sessions')->where('user_id', $user->id)->exists());
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_settings_need_a_signed_in_user(): void
    {
        $this->put('/dashboard/profile/password', ['password' => 'kataSandiBaru1', 'password_confirmation' => 'kataSandiBaru1'])
            ->assertRedirect(route('login'));
    }

    public function test_failed_password_change_reopens_settings_on_the_akun_tab_with_the_error(): void
    {
        $user = $this->passwordUser();

        $this->actingAs($user)->from('/dashboard')->put('/dashboard/profile/password', [
            'password' => 'kataSandiBaru1',
            'password_confirmation' => 'kataSandiLain1',
        ])->assertRedirect('/dashboard');

        $page = $this->actingAs($user)->get('/dashboard');
        $page->assertOk();
        $page->assertSee('settingsModalOpen: true', false);
        $page->assertSee("activeSettingsTab: 'account'", false);
        $page->assertSee('Kata sandi baru dan konfirmasi tidak sama.');
        $page->assertSee('id="settings-new-password-error"', false)->assertSee('aria-invalid="true" autofocus', false);

        // Without errors Settings stays closed and opens on the general tab
        $this->actingAs($user)->get('/dashboard')
            ->assertSee('settingsModalOpen: false', false)
            ->assertSee("activeSettingsTab: 'general'", false)
            ->assertDontSee('Kata sandi baru dan konfirmasi tidak sama.');
    }

    public function test_akun_tab_of_a_google_account_offers_to_create_a_password_and_has_no_github(): void
    {
        $user = $this->googleUser();

        $page = $this->actingAs($user)->get('/dashboard');

        $page->assertOk();
        $page->assertSee('id="settings-tab-account"', false);
        $page->assertSee('Cara masuk');
        $page->assertSee('Sudah terhubung ke akunmu');
        $page->assertSee('Buat kata sandi');
        $page->assertSee('Akunmu masuk lewat Google. Buat kata sandi supaya kamu juga bisa masuk dengan email.');
        $page->assertSee('action="' . route('profile.password') . '"', false);
        $page->assertDontSee('name="current_password"', false);
        $this->assertStringNotContainsStringIgnoringCase('github', $page->getContent());
    }

    public function test_akun_tab_of_an_email_account_changes_the_password_and_offers_google(): void
    {
        $user = $this->passwordUser();

        $page = $this->actingAs($user)->get('/dashboard');

        $page->assertOk();
        $page->assertSee('Ubah kata sandi');
        $page->assertDontSee('name="current_password"', false);
        $page->assertSee('Perbarui kata sandi');
        $page->assertSee('Belum terhubung');
        $page->assertSee('href="/auth/google/redirect"', false);
        $page->assertSee(self::EMAIL);
        $this->assertStringNotContainsStringIgnoringCase('github', $page->getContent());
    }

    // ------------------------------------------------------------------
    // Regressions: problems found in the first version of this change
    // ------------------------------------------------------------------

    /**
     * Was: every auth POST used an un-prefixed `throttle:N,1`. Laravel keys those limits by IP only (not by
     * route), so /login (20), /daftar, /lupa-kata-sandi and /reset-kata-sandi (6) shared ONE counter. The six
     * sign-in attempts that end in "Terlalu banyak percobaan" used up the whole /lupa-kata-sandi budget, so
     * the next step the page suggests answered HTTP 429.
     */
    public function test_a_locked_out_user_can_still_ask_for_a_reset_link(): void
    {
        Notification::fake();
        $user = $this->passwordUser();

        for ($i = 1; $i <= 6; $i++) {
            $this->from('/login')->post('/login', ['email' => self::EMAIL, 'password' => "salah-{$i}-xx"])->assertRedirect('/login');
        }
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('email'));

        $response = $this->from('/lupa-kata-sandi')->post('/lupa-kata-sandi', ['email' => self::EMAIL]);

        $response->assertRedirect('/lupa-kata-sandi');
        $response->assertSessionHas('status', self::RESET_LINK_STATUS);
        Notification::assertSentTo($user, ResetPassword::class);
    }

    /** Was (same shared throttle counter): failed sign-in attempts used up the sign-up limit too (HTTP 429). */
    public function test_failed_sign_in_attempts_do_not_block_signing_up(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->from('/login')->post('/login', ['email' => 'siti@contoh.com', 'password' => "salah-{$i}-xx"])->assertRedirect('/login');
        }

        $response = $this->from('/daftar')->post('/daftar', $this->registration());

        $response->assertRedirect('/dashboard');
        $this->assertSame(1, User::where('email', 'siti@contoh.com')->count());
    }

    /**
     * Was (security): Google sign-in ends the other sessions of an unverified account, because whoever
     * registered the email first may still be signed in. Resetting the password through the emailed link is
     * the other way the real owner reclaims the account (it also marks the email verified, so a later Google
     * sign-in will not clean up either), but it left those sessions alive.
     */
    public function test_password_reset_ends_the_other_sessions_of_the_account(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->passwordUser(['email_verified_at' => null]);
        $this->storeOtherSession($user, 'sesi-pendaftar-pertama');
        $token = Password::createToken($user);

        $this->post('/reset-kata-sandi', [
            'token' => $token,
            'email' => self::EMAIL,
            'password' => 'kataSandiBaru1',
            'password_confirmation' => 'kataSandiBaru1',
        ])->assertRedirect(route('login'));

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-pendaftar-pertama']);
    }

    /**
     * Was: the controllers cast input to string before validating it ((string) $request->input('email')),
     * so a field sent as an array (email[]=...) raised "Array to string conversion" and answered HTTP 500
     * instead of a validation error. The redirects are followed, so the form page that shows the error
     * (with old() holding that array) must render too.
     */
    public function test_array_input_gets_a_validation_error_not_a_server_error(): void
    {
        $user = $this->passwordUser();
        $token = Password::createToken($user);

        $requests = [
            'POST /login email[]' => fn () => $this->followingRedirects()->from('/login')
                ->post('/login', ['email' => [self::EMAIL], 'password' => self::PASSWORD]),
            'POST /daftar name[]' => fn () => $this->followingRedirects()->from('/daftar')
                ->post('/daftar', $this->registration(['name' => ['Siti']])),
            'POST /daftar email[]' => fn () => $this->followingRedirects()->from('/daftar')
                ->post('/daftar', $this->registration(['email' => ['siti@contoh.com']])),
            'POST /lupa-kata-sandi email[]' => fn () => $this->followingRedirects()->from('/lupa-kata-sandi')
                ->post('/lupa-kata-sandi', ['email' => [self::EMAIL]]),
            'POST /reset-kata-sandi email[]' => fn () => $this->followingRedirects()->from('/reset-kata-sandi/' . $token)
                ->post('/reset-kata-sandi', [
                    'token' => $token,
                    'email' => [self::EMAIL],
                    'password' => 'kataSandiBaru1',
                    'password_confirmation' => 'kataSandiBaru1',
                ]),
            'GET /reset-kata-sandi/{token}?email[]=' => fn () => $this->get('/reset-kata-sandi/' . $token . '?email[]=' . rawurlencode(self::EMAIL)),
        ];

        $results = [];
        foreach ($requests as $label => $send) {
            $response = $send();
            $results[$label] = $response->getStatusCode()
                . ($response->exception ? ' ' . get_class($response->exception) . ': ' . $response->exception->getMessage() : '');
        }

        $this->assertSame(
            [],
            array_filter($results, fn (string $result) => (int) $result !== 200),
            'Malformed input must end on the form page with a validation error, not crash. Result per request: '
                . json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
        $this->assertSame(1, User::count());
        $this->assertGuest();
    }

    /**
     * Was: passwords were saved through the model's "hashed" cast instead of Hash::make(). The cast keeps any
     * value that already looks like a hash, so such a password was stored exactly as typed (plaintext; the
     * user could never sign in with it), and one whose cost is above BCRYPT_ROUNDS threw: HTTP 500.
     */
    #[DataProvider('hashLookingPasswords')]
    public function test_sign_up_hashes_a_password_that_looks_like_a_hash(string $password): void
    {
        $response = $this->post('/daftar', $this->registration(['password' => $password, 'password_confirmation' => $password]));

        $response->assertRedirect('/dashboard');
        $user = User::where('email', 'siti@contoh.com')->firstOrFail();
        $this->assertNotSame($password, $user->password, 'The password was stored as typed, not hashed');
        $this->assertTrue(Hash::check($password, $user->password));
    }

    /** Same problem in the reset form (the broker callback saves the raw password through the cast). */
    #[DataProvider('hashLookingPasswords')]
    public function test_reset_hashes_a_password_that_looks_like_a_hash(string $password): void
    {
        $user = $this->passwordUser();
        $token = Password::createToken($user);

        $this->post('/reset-kata-sandi', [
            'token' => $token,
            'email' => self::EMAIL,
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertNotSame($password, $user->password, 'The password was stored as typed, not hashed');
        $this->assertTrue(Hash::check($password, $user->password));
    }

    /** Same problem in Settings > Akun (PasswordController saves the raw input through the cast). */
    #[DataProvider('hashLookingPasswords')]
    public function test_settings_hashes_a_password_that_looks_like_a_hash(string $password): void
    {
        $user = $this->passwordUser();

        $this->actingAs($user)->from('/dashboard')->put('/dashboard/profile/password', [
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertRedirect('/dashboard')->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertNotSame($password, $user->password, 'The password was stored as typed, not hashed');
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public static function hashLookingPasswords(): array
    {
        $rest = str_repeat('a', 53);

        return [
            'bcrypt-like, cost within BCRYPT_ROUNDS' => ['$2y$04$' . $rest],
            'bcrypt-like, cost above BCRYPT_ROUNDS' => ['$2y$31$' . $rest],
        ];
    }
}
