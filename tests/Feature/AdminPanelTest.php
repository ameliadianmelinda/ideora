<?php

namespace Tests\Feature;

use App\Models\Inbox;
use App\Models\Payment;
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

    protected const ADMIN_EMAIL = 'admin@ideora.test';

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
            'name' => 'Admin Ideora',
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

    /** A payment, by default paid. Pending ones can be paid until 15 minutes after they were made. */
    protected function payment(User $user, string $package = 'starter', string $status = 'settlement', int $daysAgo = 0, ?string $qr = 'https://contoh.test/qr'): Payment
    {
        $at = now()->subDays($daysAgo);
        $pack = config("midtrans.packages.{$package}");
        $payment = Payment::create([
            'user_id' => $user->id, 'workspace_id' => $user->current_workspace_id, 'package' => $package,
            'tokens' => $pack['tokens'], 'amount' => $pack['price'], 'order_id' => 'IDEORA-' . (Payment::count() + 1) . '-' . strtoupper($package),
            'status' => $status, 'qr_url' => $qr, 'expires_at' => $at->copy()->addMinutes(15), 'paid_at' => $status === 'settlement' ? $at : null,
        ]);
        $payment->forceFill(['created_at' => $at])->save();

        return $payment;
    }

    protected function tokenUse(User $user, string $description, int $amount = -10, string $type = 'generation'): WorkspaceTransaction
    {
        return WorkspaceTransaction::create(['workspace_id' => $user->current_workspace_id, 'user_id' => $user->id, 'type' => $type, 'amount' => $amount, 'description' => $description]);
    }

    public static function adminPages(): array
    {
        return [
            'ringkasan' => ['/admin'],
            'pembayaran' => ['/admin/payments'],
            'kelola token' => ['/admin/tokens'],
            'saldo workspace' => ['/admin/tokens?tab=saldo'],
            'pengguna' => ['/admin/users'],
            'workspace' => ['/admin/workspaces'],
            'proyek' => ['/admin/projects'],
            'pengaturan' => ['/admin/account'],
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

    #[DataProvider('adminPages')]
    public function test_admins_can_open_every_page(string $url): void
    {
        $this->actingAs($this->admin())->get($url)->assertOk();
    }

    public function test_admins_can_open_every_page_when_there_is_no_data_yet(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin')->assertOk()->assertSee('Belum ada pembayaran')->assertSee('Belum ada pengguna');
        $this->get('/admin/payments')->assertOk()->assertSee('Data transaksi belum tersedia');
        $this->get('/admin/tokens')->assertOk()->assertSee('Data transaksi tidak tersedia');
        $this->get('/admin/tokens?tab=saldo')->assertOk()->assertSee('Data workspace tidak tersedia');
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
            'name' => 'Admin Ideora',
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
        $this->actingAs($admin)->post(route('payment.store'), ['package' => 'starter'])->assertRedirect(route('admin.overview'));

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

    public function test_the_overview_shows_revenue_users_and_recent_activity(): void
    {
        $budi = $this->customer();
        $sari = $this->customer(['name' => 'Sari Dewi', 'email' => 'sari@contoh.com'], 'Studio Sari');
        $this->payment($budi);
        $this->payment($sari, 'popular');
        $this->payment($sari, 'developer', 'expire');

        $this->actingAs($this->admin())->get('/admin')
            ->assertOk()
            ->assertSee('Rp 68.000')
            ->assertSee('Paket Populer')
            ->assertSee('Gagal')
            ->assertSee('Sari Dewi')
            ->assertSee('budi@contoh.com')
            ->assertDontSee('Saldo token')
            ->assertViewHas('stats', fn ($stats) => $stats['users'] === 2 && $stats['revenue_total'] === 68000 && $stats['payments_month'] === 2)
            ->assertViewHas('recentUsers', fn ($users) => ! $users->contains('email', self::ADMIN_EMAIL));
    }

    public function test_the_payments_page_shows_the_status_of_every_payment(): void
    {
        $budi = $this->customer();
        $paid = $this->payment($budi);
        $waiting = $this->payment($budi, 'popular', 'pending');
        $failed = [
            $this->payment($budi, 'developer', 'expire'),
            $this->payment($budi, 'developer', 'pending', daysAgo: 1), // Time is up, but nobody asked Midtrans since
            $this->payment($budi, 'developer', 'pending', qr: null),   // Midtrans could not make the QR
        ];
        $this->assertSame('success', $paid->result());
        $this->assertSame('waiting', $waiting->result());
        foreach ($failed as $payment) {
            $this->assertSame('failed', $payment->result());
        }

        $this->actingAs($this->admin());
        $this->get('/admin/payments')
            ->assertOk()->assertDontSee('simulasi')->assertDontSee('150 token')
            ->assertViewHas('summary', ['revenue' => 19000, 'success' => 1, 'waiting' => 1, 'failed' => 3])
            ->assertViewHas('payments', fn ($payments) => $payments->total() === 5);

        // The filter follows the same rules as the badge
        foreach (['success' => [$paid], 'waiting' => [$waiting], 'failed' => $failed] as $status => $expected) {
            $this->get("/admin/payments?status={$status}")->assertViewHas('payments', fn ($payments) => $payments->pluck('id')->sort()->values()->all() === array_column($expected, 'id'));
        }
    }

    public function test_the_payments_page_filters_by_period_and_search(): void
    {
        $budi = $this->customer();
        $sari = $this->customer(['name' => 'Sari Dewi', 'email' => 'sari@contoh.com'], 'Studio Sari');
        $old = $this->payment($budi, daysAgo: 40);
        $new = $this->payment($sari, 'popular');

        $this->actingAs($this->admin());

        foreach (['period=30' => $new, 'q=budi' => $old, 'q=sari@contoh' => $new, 'q=' . $old->order_id => $old] as $query => $expected) {
            $this->get('/admin/payments?' . $query)->assertViewHas('payments', fn ($payments) => $payments->pluck('id')->all() === [$expected->id]);
        }

        $this->get('/admin/payments?q=tidak-ada-yang-cocok')->assertSee('Tidak ada yang cocok');
    }

    public function test_a_payment_opens_its_details(): void
    {
        $budi = $this->customer();
        $paid = $this->payment($budi, 'popular');
        $expired = $this->payment($budi, 'starter', 'expire');
        $noQr = $this->payment($budi, 'starter', 'pending', qr: null);

        $this->actingAs($this->admin());
        $this->get('/admin/payments')->assertSee(route('admin.payments.show', $paid));
        $this->get(route('admin.payments.show', $paid))->assertOk()
            ->assertSee('Rp 49.000')->assertSee('Berhasil')->assertSee($paid->order_id)->assertSee('budi@contoh.com')->assertSee('Tim Budi')->assertDontSee('Alasan gagal');
        $this->get(route('admin.payments.show', $expired))->assertSee('Gagal')->assertSee('Tidak dibayar sampai batas waktu habis');
        $this->get(route('admin.payments.show', $noQr))->assertSee('Kode QR tidak berhasil dibuat');
        $this->get('/admin/payments/TIDAK-ADA')->assertNotFound();

        $this->actingAs($budi)->get(route('admin.payments.show', $paid))->assertNotFound();
    }

    public function test_the_tokens_page_shows_balances_and_searches_the_history(): void
    {
        $budi = $this->customer();
        $sari = $this->customer(['name' => 'Sari Dewi', 'email' => 'sari@contoh.com'], 'Studio Sari');
        $this->tokenUse($budi, 'Generate proyek: Aplikasi Kasir');
        $this->tokenUse($sari, 'Top Up: Paket Populer (+150 Token)', 150, 'top_up');
        $this->tokenUse($sari, 'Penyesuaian Admin: Koreksi (-5 Token)', -5);

        $this->actingAs($this->admin());
        $this->get('/admin/tokens')->assertOk()
            ->assertSee('Aplikasi Kasir')->assertSee('Penyesuaian admin')
            ->assertViewHas('summary', ['balance' => 140, 'in' => 150, 'out' => 15]);

        $this->get('/admin/tokens?q=kasir')->assertSee('Aplikasi Kasir')->assertDontSee('Paket Populer');
        $this->get('/admin/tokens?q=Studio+Sari')->assertSee('Paket Populer')->assertDontSee('Aplikasi Kasir');
        $this->get('/admin/tokens?q=tidak-ada')->assertSee('Data transaksi tidak tersedia');

        $this->get('/admin/tokens?tab=saldo&q=budi')->assertSee('Tim Budi')->assertSee('70')->assertDontSee('Studio Sari');
    }

    public function test_admins_can_change_a_balance_and_the_owner_hears_about_added_tokens(): void
    {
        $budi = $this->customer();
        $workspace = $budi->currentWorkspace;
        $this->actingAs($this->admin());

        $this->post(route('admin.workspaces.adjust-tokens', $workspace), ['action' => 'add', 'tokens' => 25, 'reason' => 'Kompensasi gangguan'])->assertSessionHas('success');
        $this->assertSame(95, (int) $workspace->fresh()->tokens_balance);
        $message = Inbox::where('user_id', $budi->id)->where('type', 'billing')->sole();
        $this->assertSame('Admin ideora', $message->sender);
        $this->assertStringContainsString('Catatan: Kompensasi gangguan', $message->content);
        $this->assertStringEndsWith('Saldo token barumu: 95 Token.', $message->content);

        // Lowering it is only written down in the history
        $this->post(route('admin.workspaces.adjust-tokens', $workspace), ['action' => 'set', 'tokens' => 60])->assertSessionHas('success');
        $this->assertSame([60, 1], [(int) $workspace->fresh()->tokens_balance, Inbox::count()]);
        $this->assertSame([25, -35], WorkspaceTransaction::orderBy('id')->pluck('amount')->map(fn ($amount) => (int) $amount)->all());
        $this->assertSame(['adjustment'], WorkspaceTransaction::distinct()->pluck('type')->all());

        // Also for the older ones, the user sees them as changes by an admin
        $this->tokenUse($budi, 'Penyesuaian Admin: Lama (-5 Token)', -5);
        $this->actingAs($budi)->get('/dashboard/analytics')->assertOk()->assertSee('Penyesuaian admin')->assertDontSee('>Generate proyek<', false);
    }

    public function test_token_information_is_only_on_the_tokens_page(): void
    {
        $this->customer();
        $this->actingAs($this->admin());

        foreach (['/admin/users', '/admin/workspaces', '/admin/payments'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Saldo token')->assertDontSee('adjust-tokens')->assertDontSee('+ Token');
        }
    }

    /** Users choose these names. Inside an inline script a quote would end the text and run the rest as code. */
    public function test_names_never_end_up_inside_the_scripts_of_the_admin_buttons(): void
    {
        $name = "x');alert(1);//";
        $user = $this->customer(['name' => $name, 'email_verified_at' => null], $name);
        Project::create(['user_id' => $user->id, 'workspace_id' => $user->current_workspace_id, 'title' => $name, 'slug' => 'x', 'description' => 'x', 'prd_markdown' => '# PRD']);
        $this->actingAs($this->admin());

        foreach (['/admin/users' => 3, '/admin/workspaces' => 1, '/admin/projects' => 1, '/admin/tokens?tab=saldo' => 0] as $url => $confirms) {
            $html = $this->get($url)->assertOk()->assertSee($name)->getContent();
            preg_match_all('/\son[a-z]+="([^"]*)"/', $html, $scripts);
            $this->assertStringNotContainsString('alert(1)', implode("\n", $scripts[1]));
            $this->assertSame($confirms, substr_count($html, 'onsubmit="return confirm(this.dataset.confirm)"'));
        }
    }

    public function test_odd_filter_values_are_ignored(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin/payments?period=999&status=apa')->assertOk()->assertSee('Semua waktu');
        $this->get('/admin/payments?q[]=x&period[]=7&status[]=x')->assertOk();
        $this->get('/admin/tokens?q[]=x&period[]=7&tab[]=x')->assertOk();
        $this->get('/admin/users?q[]=x')->assertOk();
    }

    public function test_the_user_home_has_a_project_search(): void
    {
        $budi = $this->customer();
        $this->actingAs($budi)->get('/dashboard')->assertOk()->assertDontSee('id="project-search"', false);

        Project::create(['user_id' => $budi->id, 'workspace_id' => $budi->current_workspace_id, 'title' => "Kasir 'Warung' <b>", 'slug' => 'kasir', 'description' => 'x', 'prd_markdown' => '# PRD']);
        $this->get('/dashboard')->assertOk()->assertSee('id="project-search"', false)->assertSee('Proyek tidak ditemukan')->assertDontSee('<b>', false);
    }

    public function test_the_projects_menu_opens_a_page_with_a_search(): void
    {
        $budi = $this->customer();
        $siti = $this->customer(['name' => 'Siti', 'email' => 'siti@contoh.com'], 'Tim Siti');
        foreach ([[$budi, 'Kasir Warung', 'kasir'], [$siti, 'Rahasia Siti', 'rahasia']] as [$owner, $title, $slug]) {
            Project::create(['user_id' => $owner->id, 'workspace_id' => $owner->current_workspace_id, 'title' => $title, 'slug' => $slug, 'description' => 'x', 'prd_markdown' => '# PRD']);
        }

        $this->get('/dashboard/projects')->assertRedirect('/login');
        $this->actingAs($budi)->get('/dashboard')->assertOk()->assertSee('href="/dashboard/projects"', false);
        $this->get('/dashboard/projects')->assertOk()
            ->assertSee('id="project-search"', false)
            ->assertSee('Kasir Warung')
            ->assertSee('Proyek tidak ditemukan')
            ->assertDontSee('Rahasia Siti');
    }

    // ------------------------------------------------------------------
    // Users, workspaces, projects
    // ------------------------------------------------------------------

    public function test_the_users_page_lists_customers_but_not_admins(): void
    {
        $budi = $this->customer();
        $this->payment($budi, 'popular');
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
            ->assertSee('Budi Santoso');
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

    public function test_the_settings_page_only_shows_the_admin_account(): void
    {
        $admin = $this->admin();
        $page = $this->actingAs($admin)->get('/admin/account')->assertOk()
            ->assertSee('Pengaturan')->assertSee('Admin Ideora')->assertSee(self::ADMIN_EMAIL)->assertDontSee('kata sandi');
        $this->assertStringNotContainsString('<input type="password"', $page->getContent());

        // Neither the old address nor the form of normal users changes the account
        $data = ['name' => 'Diganti', 'current_password' => self::ADMIN_PASSWORD, 'password' => 'kata-sandi-baru', 'password_confirmation' => 'kata-sandi-baru'];
        $this->put('/admin/account/password', $data)->assertNotFound();
        $this->put('/dashboard/profile/password', $data);
        $this->put('/dashboard/profile/update', $data);
        $this->assertSame('Admin Ideora', $admin->fresh()->name);
        $this->assertTrue(Hash::check(self::ADMIN_PASSWORD, $admin->fresh()->password));
    }

    // ------------------------------------------------------------------
    // php artisan admin:create
    // ------------------------------------------------------------------

    public function test_the_command_creates_a_verified_admin(): void
    {
        $this->artisan('admin:create', ['--email' => ' Admin@Ideora.test ', '--name' => 'Admin Satu'])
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
