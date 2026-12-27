<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\Auth\EmailAuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\SocialiteController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProjectScreenController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\EnsureHasWorkspace;
use App\Http\Middleware\EnsureUserIsAdmin;

Route::get('/', function () {
    return view('landing-page');
});

// Sign in / sign up with email (or Google, below) and "Lupa kata sandi".
// Every throttle has its own prefix (3rd argument): without it Laravel keys all of them by IP only,
// so failed sign-ins would also use up the sign-up and reset-link limits.
Route::middleware('guest')->group(function () {
    Route::get('/login', [EmailAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [EmailAuthController::class, 'login'])->middleware('throttle:20,1,auth-login')->name('login.store');
    Route::get('/daftar', [EmailAuthController::class, 'showRegister'])->name('register');
    Route::post('/daftar', [EmailAuthController::class, 'register'])->middleware('throttle:6,1,auth-register')->name('register.store');

    Route::get('/lupa-kata-sandi', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/lupa-kata-sandi', [PasswordResetController::class, 'email'])->middleware('throttle:6,1,auth-reset-link')->name('password.email');
    Route::get('/reset-kata-sandi/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-kata-sandi', [PasswordResetController::class, 'update'])->middleware('throttle:6,1,auth-reset')->name('password.update');
});

// Email verification of email sign-ups (a signed-out visitor is sent to /login and comes back here)
Route::middleware('auth')->group(function () {
    Route::get('/verifikasi-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1,verify-email'])->name('verification.verify');
    Route::post('/verifikasi-email/kirim-ulang', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:3,1,verify-email-send')->name('verification.send');
});

// Google sign-in (also used from Settings to link Google to an existing account)
Route::get('/auth/{provider}/redirect', [SocialiteController::class, 'redirectToProvider'])
    ->whereIn('provider', SocialiteController::PROVIDERS);
Route::get('/auth/{provider}/callback', [SocialiteController::class, 'handleProviderCallback'])
    ->whereIn('provider', SocialiteController::PROVIDERS);
Route::post('/logout', [SocialiteController::class, 'logout'])->name('logout');

// Public Project Share Routes
Route::get('/shared/project/{slug}', function ($slug) {
    $project = \App\Models\Project::with([
        'techStacks',
        'milestones',
        'roadmaps',
        'dbSchemas.columns',
        'costs'
    ])
    ->where('slug', $slug)
    ->firstOrFail();

    // Construct the raw Markdown text
    $markdown = "# SPESIFIKASI PROYEK: " . $project->title . "\n\n";
    $markdown .= "## DESKRIPSI\n" . ($project->description ?? 'Tidak ada deskripsi.') . "\n\n";

    if ($project->prd_markdown) {
        $markdown .= "## PRODUCT REQUIREMENT DOCUMENT (PRD)\n" . $project->prd_markdown . "\n\n";
    }

    if ($project->techStacks->isNotEmpty()) {
        $markdown .= "## TECH STACK\n";
        foreach ($project->techStacks as $tech) {
            $markdown .= "* **" . $tech->layer . "**: " . $tech->name . " - " . $tech->description . "\n";
        }
        $markdown .= "\n";
    }

    if ($project->dbSchemas->isNotEmpty()) {
        $markdown .= "## SKEMA DATABASE (DATABASE SCHEMA)\n";
        foreach ($project->dbSchemas as $schema) {
            $markdown .= "### Tabel: " . $schema->table_name . " (" . ($schema->table_desc ?? 'Tidak ada deskripsi.') . ")\n";
            $markdown .= "| Kolom | Tipe Data | Nullable | Keterangan |\n";
            $markdown .= "| :--- | :--- | :--- | :--- |\n";
            foreach ($schema->columns as $col) {
                // The AI stores "No" / "Yes" (text) for nullable, so read the text instead of its truthiness
                $nullable = trim((string) $col->nullable);
                $nullableLabel = match (true) {
                    (bool) preg_match('/^(no|tidak|false|0|not\s*null|required|wajib)\b/i', $nullable) => 'Tidak',
                    (bool) preg_match('/^(yes|ya|true|1|null|nullable|optional|opsional)\b/i', $nullable) => 'Ya',
                    default => $nullable !== '' ? $nullable : '-',
                };
                $markdown .= "| " . $col->name . " | " . $col->type . " | " . $nullableLabel . " | " . ($col->desc ?? '-') . " |\n";
            }
            $markdown .= "\n";
        }
    }

    if ($project->roadmaps->isNotEmpty()) {
        // Milestones and tasks (older projects: numbered steps), in Indonesian
        $markdown .= "## ROADMAP PENGEMBANGAN (DEVELOPMENT ROADMAP)\n";
        $markdown .= \App\Services\WorkPlan::markdown($project->milestones, $project->roadmaps, 'id') . "\n\n";
    }

    return response($markdown)
        ->header('Content-Type', 'text/plain; charset=UTF-8')
        ->header('Cache-Control', 'no-cache, must-revalidate');
})->name('projects.share');

// Admin panel: accounts made with `php artisan admin:create`. Other users get a 404.
Route::prefix('admin')->middleware(['auth', EnsureUserIsAdmin::class])->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'overview'])->name('overview');
    Route::get('payments', [AdminController::class, 'payments'])->name('payments');
    Route::get('payments/{payment:order_id}', [AdminController::class, 'payment'])->name('payments.show');
    Route::get('tokens', [AdminController::class, 'tokens'])->name('tokens');
    Route::get('users', [AdminController::class, 'users'])->name('users');
    Route::get('workspaces', [AdminController::class, 'workspaces'])->name('workspaces');
    Route::get('projects', [AdminController::class, 'projects'])->name('projects');
    Route::get('account', [AdminController::class, 'account'])->name('account');

    // Admin action management
    Route::post('users/{user}/verify-email', [AdminController::class, 'verifyUserEmail'])->name('users.verify-email');
    Route::post('users/{user}/toggle-role', [AdminController::class, 'toggleUserRole'])->name('users.toggle-role');
    Route::delete('users/{user}', [AdminController::class, 'deleteUser'])->name('users.delete');

    Route::post('workspaces/{workspace}/adjust-tokens', [AdminController::class, 'adjustWorkspaceTokens'])->name('workspaces.adjust-tokens');
    Route::delete('workspaces/{workspace}', [AdminController::class, 'deleteWorkspace'])->name('workspaces.delete');

    Route::delete('projects/{project}', [AdminController::class, 'deleteProject'])->name('projects.delete');

    // Questions sent from the help popup
    Route::get('support', [AdminController::class, 'support'])->name('support');
    Route::post('support/{inbox}/reply', [AdminController::class, 'replySupport'])->whereNumber('inbox')->name('support.reply');
});

Route::prefix('dashboard')->middleware(['auth', EnsureHasWorkspace::class])->group(function () {
    Route::put('/profile/update', function (Illuminate\Http\Request $request) {
        $data = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        auth()->user()->update($data);

        return redirect()->back()->with('success', 'Nama profil Anda berhasil diperbarui!');
    })->name('profile.update');

    // Settings > Akun: create (Google accounts) or change the password used for email sign-in
    Route::put('/profile/password', [PasswordController::class, 'update'])->middleware('throttle:6,1,profile-password')->name('profile.password');

    Route::get('/new', function () {
        return view('dashboard.new');
    })->name('dashboard.new');

    Route::get('/', function () {
        return view('dashboard.home', [
            'projects' => auth()->user()->accessibleProjects(),
            'workspaces' => auth()->user()->workspaces,
        ]);
    })->name('dashboard.home');

    // Proyek menu: every project of the user, with a search box
    Route::get('projects', function () {
        return view('dashboard.projects', [
            'projects' => auth()->user()->accessibleProjects(),
            'workspaces' => auth()->user()->workspaces,
        ]);
    })->name('dashboard.projects');

    // "Tanya tim" in the help popup (limits itself to a few questions an hour)
    Route::post('help', [HelpController::class, 'ask'])->name('help.ask');

    // Dedicated Inbox route
    Route::get('inbox', function () {
        return view('dashboard.inbox', [
            'activeId' => 'inbox',
            'title' => 'Inbox'
        ]);
    });

    // Dedicated Pricing route
    Route::get('pricing', function () {
        return view('dashboard.pricing', [
            'activeId' => 'pricing',
            'title' => 'Pricing'
        ]);
    });

    // Dedicated Analytics route
    Route::get('analytics', function () {
        $projects = auth()->user()->currentWorkspace
            ? auth()->user()->currentWorkspace->projects()->with(['techStacks', 'roadmaps', 'dbSchemas'])->latest()->get()
            : collect();
        return view('dashboard.analytics', [
            'activeId' => 'analytics',
            'title' => 'Analytics',
            'projects' => $projects
        ]);
    });

    // Generic dashboard pages mapping
    $pages = [
        'settings' => ['settings', 'Settings'],
    ];

    foreach ($pages as $uri => $data) {
        Route::get($uri, function () use ($data) {
            return view('dashboard.generic', [
                'activeId' => $data[0],
                'title' => $data[1]
            ]);
        });
    }

    // Dedicated project detail route
    Route::get('projects/{slug}', function ($slug) {
        $project = \App\Models\Project::with([
            'techStacks',
            'milestones',
            'roadmaps',
            'dbSchemas.columns',
            'costs'
        ])
        ->where('slug', $slug)
        ->whereIn('workspace_id', auth()->user()->workspaces->pluck('id'))
        ->firstOrFail();

        return view('dashboard.project-show-wrapper', [
            'project' => $project,
        ]);
    });

    // UI prototype screens of the project studio
    Route::get('projects/{slug}/screens/{screen}/preview', [ProjectScreenController::class, 'preview'])
        ->whereNumber('screen')->name('projects.screens.preview');

    Route::post('inbox/read/{id}', function ($id) {
        auth()->user()->inboxes()->findOrFail($id)->update(['unread' => false]);
        return response()->json(['success' => true]);
    });

    // Workspace Action Routes
    Route::post('workspaces/switch/{id}', [WorkspaceController::class, 'switchWorkspace'])->name('workspaces.switch');
    Route::post('workspaces/create', [WorkspaceController::class, 'createWorkspace'])->name('workspaces.create');
    Route::post('workspaces/rename', [WorkspaceController::class, 'renameWorkspace'])->name('workspaces.rename');
    Route::post('workspaces/delete', [WorkspaceController::class, 'deleteWorkspace'])->name('workspaces.delete');
    Route::post('workspaces/invite', [WorkspaceController::class, 'inviteMember'])->name('workspaces.invite');
    Route::post('workspaces/invite/{id}/cancel', [WorkspaceController::class, 'cancelInvitation'])->name('workspaces.invite.cancel');
    Route::post('workspaces/leave', [WorkspaceController::class, 'leaveWorkspace'])->name('workspaces.leave');
    Route::post('workspaces/kick/{id}', [WorkspaceController::class, 'kickMember'])->name('workspaces.kick');
    Route::post('inbox/invitation/{id}/respond', [WorkspaceController::class, 'respondInvitation'])->name('inbox.invitation.respond');
});

// Token payments with QRIS (Midtrans). Every new QR is a request to Midtrans, so those are limited per user.
Route::middleware(['auth', EnsureHasWorkspace::class])->group(function () {
    Route::post('/langganan/bayar', [PaymentController::class, 'store'])->middleware('throttle:10,1,payment')->name('payment.store');
    Route::get('/langganan/bayar/{payment:order_id}', [PaymentController::class, 'show'])->name('payment.show');
    Route::post('/langganan/bayar/{payment:order_id}/ulang', [PaymentController::class, 'regenerate'])->middleware('throttle:10,1,payment')->name('payment.regenerate');
    Route::get('/langganan/bayar/{payment:order_id}/status', [PaymentController::class, 'status'])->name('payment.status');
});

// Called by the Midtrans server when a payment changes, so without sign-in, session and CSRF token
Route::post('/midtrans/notification', [PaymentController::class, 'notification'])->withoutMiddleware('web')->name('payment.notification');
