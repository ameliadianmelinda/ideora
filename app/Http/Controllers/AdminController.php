<?php

namespace App\Http\Controllers;

use App\Models\Inbox;
use App\Models\Payment;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceTransaction;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin panel (/admin): users, workspaces, projects, payments (Rupiah) and tokens. Token information is only on the tokens page.
 * Routes are guarded by EnsureUserIsAdmin. Admin accounts themselves are left out of every list.
 */
class AdminController extends Controller
{
    protected const PER_PAGE = 20;

    /** Period filter of the payments and tokens pages: query value => days. */
    public const PERIODS = ['7' => 7, '30' => 30, '90' => 90];

    public function overview()
    {
        $weekAgo = now()->subDays(7);
        $paid = Payment::withResult('success');
        $customers = User::where('role', User::ROLE_USER);

        $stats = [
            'revenue_total' => (int) (clone $paid)->sum('amount'),
            'revenue_month' => (int) (clone $paid)->where('paid_at', '>=', now()->startOfMonth())->sum('amount'),
            'payments_month' => (clone $paid)->where('paid_at', '>=', now()->startOfMonth())->count(),
            'users' => (clone $customers)->count(),
            'users_week' => (clone $customers)->where('created_at', '>=', $weekAgo)->count(),
            'projects' => Project::count(),
            'projects_week' => Project::where('created_at', '>=', $weekAgo)->count(),
        ];

        return view('admin.overview', [
            'stats' => $stats,
            'recentPayments' => Payment::with('user')->latest()->orderByDesc('id')->limit(5)->get(),
            'recentUsers' => (clone $customers)->latest()->orderByDesc('id')->limit(5)->get(),
        ]);
    }

    /**
     * Pembayaran: every payment with its status. A row opens payment() below.
     */
    public function payments(Request $request)
    {
        $status = in_array($request->query('status'), ['success', 'waiting', 'failed'], true) ? $request->query('status') : 'all';
        $period = $this->period($request);
        $search = $this->searchTerm($request);

        $query = Payment::query()
            ->when($period !== 'all', fn (Builder $query) => $query->where('created_at', '>=', now()->subDays(self::PERIODS[$period])))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('order_id', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))));

        return view('admin.payments', [
            'status' => $status,
            'period' => $period,
            'search' => $search,
            'summary' => [
                'revenue' => (int) (clone $query)->withResult('success')->sum('amount'),
                'success' => (clone $query)->withResult('success')->count(),
                'waiting' => (clone $query)->withResult('waiting')->count(),
                'failed' => (clone $query)->withResult('failed')->count(),
            ],
            'payments' => $query->when($status !== 'all', fn (Builder $query) => $query->withResult($status))
                ->with('user')->latest()->orderByDesc('id')
                ->paginate(self::PER_PAGE)->withQueryString(),
        ]);
    }

    public function payment(Payment $payment)
    {
        return view('admin.payment', ['payment' => $payment->load(['user', 'workspace'])]);
    }

    /**
     * Kelola token: the token history (default) or the balance of every workspace, where the admin can change it.
     */
    public function tokens(Request $request)
    {
        $tab = $request->query('tab') === 'saldo' ? 'saldo' : 'riwayat';
        $period = $this->period($request);
        $search = $this->searchTerm($request);
        $like = "%{$search}%";
        $person = fn (Builder $user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like);

        $list = $tab === 'saldo'
            ? Workspace::with('owner')
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('name', 'like', $like)
                    ->orWhereHas('owner', $person)))
            : WorkspaceTransaction::with(['user', 'workspace'])
                ->when($period !== 'all', fn (Builder $query) => $query->where('created_at', '>=', now()->subDays(self::PERIODS[$period])))
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('description', 'like', $like)
                    ->orWhereHas('user', $person)
                    ->orWhereHas('workspace', fn (Builder $workspace) => $workspace->where('name', 'like', $like))));

        return view('admin.tokens', [
            'tab' => $tab,
            'period' => $period,
            'search' => $search,
            'summary' => [
                'balance' => (int) Workspace::sum('tokens_balance'),
                'in' => (int) WorkspaceTransaction::where('amount', '>', 0)->sum('amount'),
                'out' => -1 * (int) WorkspaceTransaction::where('amount', '<', 0)->sum('amount'),
            ],
            'rows' => $list->latest()->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString(),
        ]);
    }

    public function users(Request $request)
    {
        $search = $this->searchTerm($request);
        $customers = User::where('role', User::ROLE_USER);

        $users = (clone $customers)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->withCount(['workspaces', 'projects'])
            ->withSum(['payments as paid_total' => fn (Builder $query) => $query->withResult('success')], 'amount')
            ->latest()->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.users', [
            'search' => $search,
            'users' => $users,
            'summary' => [
                'total' => (clone $customers)->count(),
                'verified' => (clone $customers)->whereNotNull('email_verified_at')->count(),
                'google' => (clone $customers)->whereNotNull('google_id')->count(),
            ],
        ]);
    }

    public function workspaces(Request $request)
    {
        $search = $this->searchTerm($request);

        $workspaces = Workspace::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhereHas('owner', fn (Builder $owner) => $owner->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->with('owner')
            ->withCount(['members', 'projects'])
            ->withSum(['payments as paid_total' => fn (Builder $query) => $query->withResult('success')], 'amount')
            ->latest()->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.workspaces', [
            'search' => $search,
            'workspaces' => $workspaces,
            'summary' => [
                'total' => Workspace::count(),
                'week' => Workspace::where('created_at', '>=', now()->subDays(7))->count(),
            ],
        ]);
    }

    public function projects(Request $request)
    {
        $search = $this->searchTerm($request);

        $projects = Project::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('title', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->with(['user', 'workspace'])
            ->withCount('screens')
            ->latest()->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.projects', [
            'search' => $search,
            'projects' => $projects,
            'summary' => [
                'total' => Project::count(),
                'week' => Project::where('created_at', '>=', now()->subDays(7))->count(),
                'with_ui' => Project::where('ui_generation_count', '>', 0)->count(),
            ],
        ]);
    }

    /**
     * Pengaturan: the admin's own account, read-only. A new password is set with `php artisan admin:create`.
     */
    public function account()
    {
        return view('admin.account');
    }

    public function verifyUserEmail(User $user)
    {
        if ($user->hasVerifiedEmail()) {
            return back()->with('error', "Email {$user->email} sudah terverifikasi sebelumnya.");
        }

        $user->markEmailAsVerified();
        event(new Verified($user));

        return back()->with('success', "Email pengguna {$user->name} ({$user->email}) berhasil diverifikasi.");
    }

    public function toggleUserRole(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat mengubah role akun admin Anda sendiri.');
        }

        $newRole = $user->isAdmin() ? User::ROLE_USER : User::ROLE_ADMIN;
        $user->forceFill(['role' => $newRole])->save();

        $roleLabel = $newRole === User::ROLE_ADMIN ? 'Admin' : 'Pengguna biasa';
        return back()->with('success', "Role {$user->name} berhasil diubah menjadi {$roleLabel}.");
    }

    public function deleteUser(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun admin Anda sendiri.');
        }

        $name = $user->name;
        $user->delete();

        return back()->with('success', "Akun pengguna {$name} berhasil dihapus.");
    }

    public function adjustWorkspaceTokens(Request $request, Workspace $workspace)
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:add,set'],
            'tokens' => ['required', 'integer', 'min:0', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = ($validated['reason'] ?? null) ?: 'Penyesuaian oleh Admin';
        $tokens = (int) $validated['tokens'];

        DB::transaction(function () use ($workspace, $validated, $tokens, $reason) {
            $prev = $workspace->tokens_balance;
            if ($validated['action'] === 'set') {
                $diff = $tokens - $prev;
                $workspace->update(['tokens_balance' => $tokens]);
            } else {
                $diff = $tokens;
                $workspace->increment('tokens_balance', $tokens);
            }

            if ($diff !== 0) {
                WorkspaceTransaction::create([
                    'workspace_id' => $workspace->id,
                    'user_id' => $workspace->owner_id ?? auth()->id(),
                    'type' => 'adjustment',
                    'amount' => $diff,
                    'price' => null,
                    'description' => "Penyesuaian Admin: {$reason} (" . ($diff > 0 ? "+{$diff}" : "{$diff}") . " Token)",
                ]);
            }

            // The owner hears about tokens that were added
            if ($diff > 0 && $workspace->owner) {
                Inbox::create([
                    'user_id' => $workspace->owner_id,
                    'type' => 'billing',
                    'sender' => 'Admin ideora',
                    'avatar' => '🎁',
                    'avatar_bg' => 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20',
                    'subject' => "Token Ditambahkan (+{$diff} Token) 🌟",
                    'content' => "Halo {$workspace->owner->name}!\n\nAdmin telah menambahkan +{$diff} Token ke workspace '{$workspace->name}'.\n\nCatatan: {$reason}\n\nSaldo token barumu: {$workspace->tokens_balance} Token.",
                    'unread' => true,
                ]);
            }
        });

        return back()->with('success', "Saldo token workspace '{$workspace->name}' berhasil diperbarui.");
    }

    public function deleteWorkspace(Workspace $workspace)
    {
        $name = $workspace->name;
        $workspace->delete();

        return back()->with('success', "Workspace '{$name}' berhasil dihapus.");
    }

    public function deleteProject(Project $project)
    {
        $title = $project->title;
        $project->delete();

        return back()->with('success', "Proyek '{$title}' berhasil dihapus.");
    }

    /**
     * Questions sent from the help popup, unanswered first.
     */
    public function support(Request $request)
    {
        $search = $this->searchTerm($request);

        return view('admin.support', [
            'search' => $search,
            'openCount' => Inbox::where('type', Inbox::TYPE_SUPPORT)->where('invitation_status', Inbox::SUPPORT_OPEN)->count(),
            'questions' => Inbox::where('type', Inbox::TYPE_SUPPORT)
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('content', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
                ->with(['user', 'workspace'])
                ->orderByRaw('CASE WHEN invitation_status = ? THEN 0 ELSE 1 END', [Inbox::SUPPORT_OPEN])
                ->latest()
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE)->withQueryString(),
        ]);
    }

    /**
     * Answers a question: the reply lands in the asker's inbox (with the question quoted).
     */
    public function replySupport(Request $request, int $inbox)
    {
        $question = Inbox::where('type', Inbox::TYPE_SUPPORT)->findOrFail($inbox);

        $data = $request->validateWithBag('reply' . $question->id, [
            'reply' => ['required', 'string', 'max:4000'],
        ], [
            'reply.required' => 'Tulis balasannya dulu.',
            'reply.max' => 'Maksimal 4000 karakter.',
        ]);

        DB::transaction(function () use ($question, $data) {
            Inbox::create([
                'user_id' => $question->user_id,
                'type' => Inbox::TYPE_SUPPORT_REPLY,
                'sender' => 'Tim ideora',
                'avatar' => '💬',
                'avatar_bg' => 'bg-violet-500/10 text-violet-300 border border-violet-500/20',
                'subject' => "Balasan: {$question->subject}",
                'content' => trim($data['reply']) . "\n\n—\nPertanyaanmu:\n{$question->content}",
                'unread' => true,
            ]);

            $question->update(['invitation_status' => Inbox::SUPPORT_ANSWERED]);
        });

        return back()->with('success', 'Balasan terkirim ke Inbox ' . ($question->user->name ?? 'pengguna') . '.');
    }

    protected function period(Request $request): string
    {
        $period = $request->query('period');

        return is_string($period) && isset(self::PERIODS[$period]) ? $period : 'all';
    }

    protected function searchTerm(Request $request): string
    {
        $search = $request->query('q');

        return is_string($search) ? mb_substr(trim($search), 0, 100) : '';
    }
}
