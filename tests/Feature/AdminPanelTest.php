<?php

namespace Tests\Feature;

use App\Models\Inbox;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Admin role: accounts made with `php artisan admin:create` sign in on the normal /login page and land
 * in the read-only admin panel (/admin), which nobody else can open. Token purchases keep their price,
 * which the panel reports as revenue.
 */
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected const ADMIN_EMAIL = 'admin@buatjalan.test';

    protected const ADMIN_PASSWORD = 'rahasia-admin-1';

    protected const PASSWORD_QUESTION = 'Kata sandi (minimal 8 karakter)';

    protected const CONFIRM_QUESTION = 'Ulangi kata sandi';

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

    protected function admin(): User
    {
        $admin = User::factory()->create([
            'name' => 'Admin BuatJalan',
            'email' => self::ADMIN_EMAIL,
            'password' => self::ADMIN_PASSWORD,
        ]);
        $admin->forceFill(['role' => User::ROLE_ADMIN])->save();

        return $admin;
    }

    /** A normal user who owns a workspace (as the dashboard would have created it). */
    protected function customer(array $attributes = [], string $workspaceName = 'Tim Budi'): User
    {
        $user = User::factory()->create(array_merge([
            'name' => 'Budi Santoso',
            'email' => 'budi@contoh.com',
            'password' => 'rahasia-123',
        ], $attributes));

        $workspace = Workspace::create([
            'owner_id' => $user->id,
            'name' => $workspaceName,
            'slug' => str($workspaceName)->slug() . '-' . $user->id,
            'tokens_balance' => 70,
        ]);
        $user->workspaces()->attach($workspace->id, ['role' => 'owner']);
        $user->update(['current_workspace_id' => $workspace->id]);

        return $user->fresh();
    }

    protected function payment(User $user, int $price, string $package = 'Paket Starter', int $tokens = 50, int $daysAgo = 0): WorkspaceTransaction
    {
        $payment = WorkspaceTransaction::create([
            'workspace_id' => $user->current_workspace_id,
            'user_id' => $user->id,
            'type' => 'top_up',
            'amount' => $tokens,
            'price' => $price,
            'description' => "Top Up: {$package} (+{$tokens} Token)",
        ]);
        $payment->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        return $payment;
    }

    public static function adminPages(): array
    {
        return [
            'ringkasan' => ['/admin'],
            'pembayaran' => ['/admin/payments'],
            'semua transaksi' => ['/admin/payments?tab=all'],
            'pengguna' => ['/admin/users'],
            'workspace' => ['/admin/workspaces'],
            'proyek' => ['/admin/projects'],
            'akun admin' => ['/admin/account'],
        ];
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    #[DataProvider('adminPages')]
    public function test_guests_are_sent_to_the_login_page(string $url): void
    {
        $this->get($url)->assertRedirect(route('login'));
    }

    #[DataProvider('adminPages')]
    public function test_normal_users_get_a_404(string $url): void
    {
        $this->actingAs($this->customer())->get($url)->assertNotFound();
    }

    public function test_normal_users_cannot_use_the_admin_password_form(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->put(route('admin.password'), [
            'current_password' => 'rahasia-123',
            'password' => 'kata-sandi-baru',
            'password_confirmation' => 'kata-sandi-baru',
        ])->assertNotFound();

        $this->assertTrue(Hash::check('rahasia-123', $user->fresh()->password));
    }

    #[DataProvider('adminPages')]
    public function test_admins_can_open_every_page(string $url): void
    {
        $this->actingAs($this->admin())->get($url)->assertOk();
    }

    public function test_admins_can_open_every_page_when_there_is_no_data_yet(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin')->assertOk()->assertSee('Belum ada pembayaran')->assertSee('Belum ada pengguna');
        $this->get('/admin/payments')->assertOk()->assertSee('Belum ada pembayaran');
        $this->get('/admin/users')->assertOk()->assertSee('Belum ada pengguna');
        $this->get('/admin/workspaces')->assertOk()->assertSee('Belum ada workspace');
        $this->get('/admin/projects')->assertOk()->assertSee('Belum ada proyek');
    }

    // ------------------------------------------------------------------
    // Signing in
    // ------------------------------------------------------------------

    public function test_admin_signs_in_on_the_normal_login_page_and_lands_in_the_admin_panel(): void
    {
        $this->admin();

        $this->post('/login', ['email' => self::ADMIN_EMAIL, 'password' => self::ADMIN_PASSWORD])
            ->assertRedirect('/admin');

        $this->assertAuthenticated();
    }

    public function test_normal_users_still_land_in_the_dashboard(): void
    {
        $this->customer();

        $this->post('/login', ['email' => 'budi@contoh.com', 'password' => 'rahasia-123'])
            ->assertRedirect('/dashboard');
    }

    public function test_admin_signing_in_with_google_lands_in_the_admin_panel(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['google_id' => 'google-admin'])->save();

        $googleUser = (new SocialiteUser)->map([
            'id' => 'google-admin',
            'nickname' => null,
            'name' => 'Admin BuatJalan',
            'email' => self::ADMIN_EMAIL,
            'avatar' => null,
        ])->setRaw(['email_verified' => true])->setToken('google-access-token');
        $provider = Mockery::mock(SocialiteProvider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/auth/google/callback')->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_signed_in_admin_opening_the_login_page_goes_to_the_admin_panel(): void
    {
        $this->actingAs($this->admin())->get('/login')->assertRedirect('/admin');
    }

    public function test_admins_are_sent_from_the_dashboard_to_the_admin_panel_without_getting_a_workspace(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/dashboard')->assertRedirect(route('admin.overview'));
        $this->actingAs($admin)->post(route('pricing.buy'), ['package' => 'starter'])->assertRedirect(route('admin.overview'));

        $this->assertSame(0, Workspace::count());
        $this->assertSame(0, WorkspaceTransaction::count());
        $this->assertFalse((bool) $admin->fresh()->has_received_bonus);
    }

    // ------------------------------------------------------------------
    // Nobody can make themselves admin
    // ------------------------------------------------------------------

    public function test_signing_up_never_creates_an_admin(): void
    {
        $this->post('/daftar', [
            'name' => 'Penyusup',
            'email' => 'penyusup@contoh.com',
            'password' => 'rahasia-123',
            'password_confirmation' => 'rahasia-123',
            'role' => User::ROLE_ADMIN,
        ])->assertRedirect('/dashboard');

        $user = User::where('email', 'penyusup@contoh.com')->firstOrFail();
        $this->assertSame(User::ROLE_USER, $user->role);
        $this->get('/admin')->assertNotFound();
    }

    public function test_the_profile_form_cannot_change_the_role(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->put(route('profile.update'), ['name' => 'Budi Baru', 'role' => User::ROLE_ADMIN]);

        $this->assertSame('Budi Baru', $user->fresh()->name);
        $this->assertSame(User::ROLE_USER, $user->fresh()->role);
    }

    public function test_admins_cannot_be_invited_to_a_workspace(): void
    {
        $this->admin();
        $owner = $this->customer();

        $this->actingAs($owner)->post(route('workspaces.invite'), ['email' => self::ADMIN_EMAIL])
            ->assertSessionHas('error', "Pengguna dengan email '" . self::ADMIN_EMAIL . "' tidak ditemukan di platform kami.");

        $this->assertSame(0, Inbox::where('type', 'invitation')->count());
    }

    // ------------------------------------------------------------------
    // Payments
    // ------------------------------------------------------------------

    public function test_buying_tokens_records_the_price_paid(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->post(route('pricing.buy'), ['package' => 'popular'])->assertSessionHas('success');

        $payment = WorkspaceTransaction::where('type', 'top_up')->firstOrFail();
        $this->assertSame(150, (int) $payment->amount);
        $this->assertSame(49000, (int) $payment->price);
        $this->assertSame('Top Up: Paket Populer (+150 Token)', $payment->description);

        // The receipt in the inbox. Checkout is still simulated, so it must not claim a gateway verified the payment
        $receipt = Inbox::where('type', 'billing')->firstOrFail();
        $this->assertSame('Tagihan ideora', $receipt->sender);
        $this->assertStringStartsWith('Terima kasih atas pembelianmu!', $receipt->content);
        $this->assertStringContainsString('Total Biaya: Rp 49.000 (Lunas)', $receipt->content);
        $this->assertStringEndsWith("Saldo token workspace 'Tim Budi' sudah diperbarui. Cek halaman Token & harga untuk melihat sisa tokenmu.", $receipt->content);
        $this->assertStringNotContainsStringIgnoringCase('midtrans', $receipt->content);
    }

    public function test_admins_can_grant_bonus_tokens_and_the_user_gets_a_message(): void
    {
        $budi = $this->customer();

        $this->actingAs($this->admin())
            ->post(route('admin.users.grant-tokens', $budi), ['amount' => 25, 'reason' => 'Kompensasi gangguan'])
            ->assertSessionHas('success');

        $this->assertSame(95, (int) $budi->currentWorkspace->fresh()->tokens_balance);

        $bonus = WorkspaceTransaction::where('type', 'bonus')->firstOrFail();
        $this->assertSame(25, (int) $bonus->amount);
        $this->assertNull($bonus->price);

        $message = Inbox::where('user_id', $budi->id)->where('type', 'billing')->firstOrFail();
        $this->assertSame('Admin ideora', $message->sender);
        $this->assertStringContainsString('Catatan: Kompensasi gangguan', $message->content);
        $this->assertStringEndsWith('Saldo token barumu: 95 Token.', $message->content);
    }

    public function test_the_overview_shows_revenue_users_and_recent_activity(): void
    {
        $budi = $this->customer();
        $sari = $this->customer(['name' => 'Sari Dewi', 'email' => 'sari@contoh.com'], 'Studio Sari');
        $this->payment($budi, 19000);
        $this->payment($sari, 49000, 'Paket Populer', 150);
        WorkspaceTransaction::create([
            'workspace_id' => $budi->current_workspace_id,
            'user_id' => $budi->id,
            'type' => 'generation',
            'amount' => -10,
            'description' => 'Generate proyek: Aplikasi Kasir',
        ]);

        $this->actingAs($this->admin())->get('/admin')
            ->assertOk()
            ->assertSee('Rp 68.000')
            ->assertSee('Paket Populer (+150 Token)')
            ->assertSee('Sari Dewi')
            ->assertSee('budi@contoh.com')
            ->assertViewHas('stats', fn ($stats) => $stats['users'] === 2 && $stats['revenue_total'] === 68000 && $stats['tokens_used'] === 10)
            ->assertViewHas('recentUsers', fn ($users) => ! $users->contains('email', self::ADMIN_EMAIL));
    }

    public function test_the_payments_page_lists_purchases_with_their_total(): void
    {
        $budi = $this->customer();
        $sari = $this->customer(['name' => 'Sari Dewi', 'email' => 'sari@contoh.com'], 'Studio Sari');
        $this->payment($budi, 19000);
        $this->payment($sari, 99000, 'Paket Developer', 500);

        $this->actingAs($this->admin())->get('/admin/payments')
            ->assertOk()
            ->assertSee('Rp 118.000')
            ->assertSee('Paket Starter (+50 Token)')
            ->assertSee('Paket Developer (+500 Token)')
            ->assertSee('Studio Sari')
            ->assertSee('simulasi');
    }

    public function test_the_payments_page_filters_by_period_and_search(): void
    {
        $budi = $this->customer();
        $sari = $this->customer(['name' => 'Sari Dewi', 'email' => 'sari@contoh.com'], 'Studio Sari');
        $this->payment($budi, 19000, daysAgo: 40);
        $this->payment($sari, 49000, 'Paket Populer', 150);

        $this->actingAs($this->admin());

        $this->get('/admin/payments?period=30')
            ->assertSee('Paket Populer (+150 Token)')
            ->assertDontSee('Paket Starter (+50 Token)')
            ->assertSee('Rp 49.000');

        $this->get('/admin/payments?q=budi')
            ->assertSee('Paket Starter (+50 Token)')
            ->assertDontSee('Paket Populer (+150 Token)');

        $this->get('/admin/payments?q=Studio+Sari')
            ->assertSee('Paket Populer (+150 Token)')
            ->assertDontSee('Paket Starter (+50 Token)');

        $this->get('/admin/payments?q=tidak-ada-yang-cocok')->assertSee('Tidak ada yang cocok');
    }

    public function test_the_all_transactions_tab_shows_token_usage(): void
    {
        $budi = $this->customer();
        $this->payment($budi, 19000);
        WorkspaceTransaction::create([
            'workspace_id' => $budi->current_workspace_id,
            'user_id' => $budi->id,
            'type' => 'generation',
            'amount' => -10,
            'description' => 'Generate proyek: Aplikasi Kasir',
        ]);

        $this->actingAs($this->admin());

        $this->get('/admin/payments')->assertDontSee('Generate proyek: Aplikasi Kasir');
        $this->get('/admin/payments?tab=all')
            ->assertOk()
            ->assertSee('Generate proyek: Aplikasi Kasir')
            ->assertSee('Top up token');
    }

    public function test_odd_filter_values_are_ignored(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin/payments?period=999&tab=apa')->assertOk()->assertSee('Semua waktu');
        $this->get('/admin/payments?q[]=x&period[]=7')->assertOk();
        $this->get('/admin/users?q[]=x')->assertOk();
    }

    // ------------------------------------------------------------------
    // Users, workspaces, projects
    // ------------------------------------------------------------------

    public function test_the_users_page_lists_customers_but_not_admins(): void
    {
        $budi = $this->customer();
        $this->payment($budi, 49000, 'Paket Populer', 150);
        $this->customer(['name' => 'Gina Lestari', 'email' => 'gina@gmail.com', 'password' => null, 'google_id' => 'google-gina'], 'Tim Gina');

        $this->actingAs($this->admin());

        $this->get('/admin/users')
            ->assertOk()
            ->assertSee('budi@contoh.com')
            ->assertSee('gina@gmail.com')
            ->assertSee('Rp 49.000')
            ->assertViewHas('users', fn ($users) => $users->total() === 2 && ! $users->getCollection()->contains('email', self::ADMIN_EMAIL))
            ->assertViewHas('summary', fn ($summary) => $summary['total'] === 2 && $summary['google'] === 1);

        $this->get('/admin/users?q=gina')
            ->assertSee('gina@gmail.com')
            ->assertDontSee('budi@contoh.com');
    }

    public function test_the_workspaces_page_lists_owners_and_balances(): void
    {
        $this->customer();

        $this->actingAs($this->admin())->get('/admin/workspaces')
            ->assertOk()
            ->assertSee('Tim Budi')
            ->assertSee('Budi Santoso')
            ->assertSee('70');
    }

    public function test_the_projects_page_lists_projects_from_every_workspace(): void
    {
        $budi = $this->customer();
        $sari = $this->customer(['name' => 'Sari Dewi', 'email' => 'sari@contoh.com'], 'Studio Sari');
        foreach ([[$budi, 'Aplikasi Kasir'], [$sari, 'Marketplace Batik']] as [$owner, $title]) {
            Project::create([
                'user_id' => $owner->id,
                'workspace_id' => $owner->current_workspace_id,
                'title' => $title,
                'slug' => str($title)->slug(),
                'description' => "Deskripsi {$title}",
                'prd_markdown' => "# {$title}",
            ]);
        }

        $this->actingAs($this->admin());

        $this->get('/admin/projects')
            ->assertOk()
            ->assertSee('Aplikasi Kasir')
            ->assertSee('Marketplace Batik')
            ->assertSee(route('projects.share', 'aplikasi-kasir'));

        $this->get('/admin/projects?q=batik')
            ->assertSee('Marketplace Batik')
            ->assertDontSee('Aplikasi Kasir');
    }

    // ------------------------------------------------------------------
    // Admin account
    // ------------------------------------------------------------------

    public function test_admins_can_change_their_password_in_the_panel(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->from('/admin/account')->put(route('admin.password'), [
            'current_password' => self::ADMIN_PASSWORD,
            'password' => 'kata-sandi-baru',
            'password_confirmation' => 'kata-sandi-baru',
        ])->assertRedirect('/admin/account')->assertSessionHas('success');

        $this->assertTrue(Hash::check('kata-sandi-baru', $admin->fresh()->password));
    }

    public function test_a_wrong_current_password_is_shown_on_the_account_page(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->from('/admin/account')->put(route('admin.password'), [
            'current_password' => 'salah-total',
            'password' => 'kata-sandi-baru',
            'password_confirmation' => 'kata-sandi-baru',
        ])->assertRedirect('/admin/account')->assertSessionHasErrorsIn('password', 'current_password');

        $this->followRedirects($this->actingAs($admin)->from('/admin/account')->put(route('admin.password'), [
            'current_password' => 'salah-total',
            'password' => 'kata-sandi-baru',
            'password_confirmation' => 'kata-sandi-baru',
        ]))->assertSee('Kata sandi saat ini salah.');

        $this->assertTrue(Hash::check(self::ADMIN_PASSWORD, $admin->fresh()->password));
    }

    // ------------------------------------------------------------------
    // php artisan admin:create
    // ------------------------------------------------------------------

    public function test_the_command_creates_a_verified_admin(): void
    {
        $this->artisan('admin:create', ['--email' => ' Admin@BuatJalan.test ', '--name' => 'Admin Satu'])
            ->expectsQuestion(self::PASSWORD_QUESTION, self::ADMIN_PASSWORD)
            ->expectsQuestion(self::CONFIRM_QUESTION, self::ADMIN_PASSWORD)
            ->assertSuccessful();

        $admin = User::where('email', self::ADMIN_EMAIL)->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertSame('Admin Satu', $admin->name);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check(self::ADMIN_PASSWORD, $admin->password));

        $this->post('/login', ['email' => self::ADMIN_EMAIL, 'password' => self::ADMIN_PASSWORD])->assertRedirect('/admin');
    }

    public function test_the_command_asks_for_the_email_and_name_when_they_are_not_given(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Email admin', self::ADMIN_EMAIL)
            ->expectsQuestion('Nama admin', 'Admin Dua')
            ->expectsQuestion(self::PASSWORD_QUESTION, self::ADMIN_PASSWORD)
            ->expectsQuestion(self::CONFIRM_QUESTION, self::ADMIN_PASSWORD)
            ->assertSuccessful();

        $this->assertTrue(User::where('email', self::ADMIN_EMAIL)->firstOrFail()->isAdmin());
    }

    public function test_the_command_refuses_the_email_of_a_normal_account(): void
    {
        $budi = $this->customer();

        $this->artisan('admin:create', ['--email' => 'budi@contoh.com'])
            ->expectsOutputToContain('sudah dipakai akun pengguna biasa')
            ->assertFailed();

        $this->assertSame(User::ROLE_USER, $budi->fresh()->role);
        $this->assertTrue(Hash::check('rahasia-123', $budi->fresh()->password));
    }

    public function test_the_command_sets_a_new_password_for_an_existing_admin(): void
    {
        $admin = $this->admin();

        $this->artisan('admin:create', ['--email' => self::ADMIN_EMAIL])
            ->expectsConfirmation('Akun admin dengan email ini sudah ada. Ganti kata sandinya?', 'yes')
            ->expectsQuestion(self::PASSWORD_QUESTION, 'kata-sandi-baru')
            ->expectsQuestion(self::CONFIRM_QUESTION, 'kata-sandi-baru')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('kata-sandi-baru', $admin->fresh()->password));
        $this->assertSame(1, User::count());
    }

    public function test_the_command_rejects_a_short_or_mismatched_password(): void
    {
        $this->artisan('admin:create', ['--email' => self::ADMIN_EMAIL, '--name' => 'Admin'])
            ->expectsQuestion(self::PASSWORD_QUESTION, 'pendek')
            ->expectsQuestion(self::CONFIRM_QUESTION, 'pendek')
            ->expectsOutputToContain('minimal 8 karakter')
            ->assertFailed();

        $this->artisan('admin:create', ['--email' => self::ADMIN_EMAIL, '--name' => 'Admin'])
            ->expectsQuestion(self::PASSWORD_QUESTION, self::ADMIN_PASSWORD)
            ->expectsQuestion(self::CONFIRM_QUESTION, 'beda-sendiri')
            ->expectsOutputToContain('belum sama')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_the_command_rejects_an_invalid_email(): void
    {
        $this->artisan('admin:create', ['--email' => 'bukan-email'])
            ->expectsOutputToContain('Format email belum benar.')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
