<?php

namespace App\Http\Controllers;

use App\Models\Inbox;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceTransaction;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin panel (/admin): read-only monitoring of users, workspaces, projects and payments.
 * Routes are guarded by EnsureUserIsAdmin. Admin accounts themselves are left out of every list.
 */
class AdminController extends Controller
{
    protected const PER_PAGE = 20;

    /** Transaction types that spend tokens (refunds give them back). */
    protected const USAGE_TYPES = ['generation', 'modification', 'ui_generation', 'refund'];

    /** Period filter of the payments page: query value => days. */
    public const PERIODS = ['7' => 7, '30' => 30, '90' => 90];

    public function overview()
    {
        $weekAgo = now()->subDays(7);
        $payments = WorkspaceTransaction::where('type', 'top_up');
        $customers = User::where('role', User::ROLE_USER);

        $stats = [
            'revenue_total' => (int) (clone $payments)->sum('price'),
            'revenue_month' => (int) (clone $payments)->where('created_at', '>=', now()->startOfMonth())->sum('price'),
            'payments_month' => (clone $payments)->where('created_at', '>=', now()->startOfMonth())->count(),
            'users' => (clone $customers)->count(),
            'users_week' => (clone $customers)->where('created_at', '>=', $weekAgo)->count(),
            'projects' => Project::count(),
            'projects_week' => Project::where('created_at', '>=', $weekAgo)->count(),
            'tokens_used' => max(0, -1 * (int) WorkspaceTransaction::whereIn('type', self::USAGE_TYPES)->sum('amount')),
            'tokens_balance' => (int) Workspace::sum('tokens_balance'),
        ];

        return view('admin.overview', [
            'stats' => $stats,
            'recentPayments' => (clone $payments)->with(['user', 'workspace'])->latest()->orderByDesc('id')->limit(5)->get(),
            'recentUsers' => (clone $customers)->latest()->orderByDesc('id')->limit(5)->get(),
        ]);
    }

    /**
     * Token purchases (default) or every token transaction, with a search and a period filter.
     */
    public function payments(Request $request)
    {
        $tab = $request->query('tab') === 'all' ? 'all' : 'payments';
        $period = is_string($request->query('period')) && isset(self::PERIODS[$request->query('period')])
            ? $request->query('period')
            : 'all';
        $search = $this->searchTerm($request);

        $query = WorkspaceTransaction::query()
            ->when($tab === 'payments', fn (Builder $query) => $query->where('type', 'top_up'))
            ->when($period !== 'all', fn (Builder $query) => $query->where('created_at', '>=', now()->subDays(self::PERIODS[$period])))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = "%{$search}%";
                $query->where(fn (Builder $query) => $query
                    ->whereHas('user', fn (Builder $user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like))
                    ->orWhereHas('workspace', fn (Builder $workspace) => $workspace->where('name', 'like', $like)));
            });

        $summary = (clone $query)->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(SUM(price), 0) as revenue')
            ->selectRaw('COALESCE(SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), 0) as tokens_in')
            ->selectRaw('COALESCE(SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END), 0) as tokens_out')
            ->first();

        return view('admin.payments', [
            'tab' => $tab,
            'period' => $period,
            'search' => $search,
            'summary' => $summary,
            'transactions' => $query->with(['user', 'workspace'])->latest()->orderByDesc('id')
                ->paginate(self::PER_PAGE)->withQueryString(),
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
            ->withSum(['transactions as paid_total' => fn (Builder $query) => $query->where('type', 'top_up')], 'price')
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
            ->withSum(['transactions as paid_total' => fn (Builder $query) => $query->where('type', 'top_up')], 'price')
            ->latest()->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.workspaces', [
            'search' => $search,
            'workspaces' => $workspaces,
            'summary' => [
                'total' => Workspace::count(),
                'tokens_balance' => (int) Workspace::sum('tokens_balance'),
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
     * Akun admin: change the admin's own password (handled by Auth\PasswordController).
     */
    public function account()
    {
        return view('admin.account');
    }

    public function grantTokens(Request $request, User $user)
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:10000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $workspace = $user->currentWorkspace ?? $user->workspaces()->first();

        if (! $workspace) {
            return back()->with('error', "Pengguna {$user->name} belum memiliki workspace.");
        }

        $amount = (int) $validated['amount'];
        $reason = $validated['reason'] ?: 'Bonus dari Admin';

        DB::transaction(function () use ($workspace, $user, $amount, $reason) {
            $workspace->increment('tokens_balance', $amount);

            WorkspaceTransaction::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'type' => 'bonus',
                'amount' => $amount,
                'price' => null,
                'description' => "Bonus Admin: {$reason} (+{$amount} Token)",
            ]);

            Inbox::create([
                'user_id' => $user->id,
                'type' => 'billing',
                'sender' => 'Admin ideora',
                'avatar' => '🎁',
                'avatar_bg' => 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20',
                'subject' => "Bonus Token Ditambahkan (+{$amount} Token) 🌟",
                'content' => "Halo {$user->name}!\n\nAdmin telah menambahkan +{$amount} Token ke workspace '{$workspace->name}'.\n\nCatatan: {$reason}\n\nSaldo token barumu: {$workspace->tokens_balance} Token.",
                'unread' => true,
            ]);
        });

        return back()->with('success', "Berhasil menambahkan +{$amount} token ke workspace '{$workspace->name}' milik {$user->name}.");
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

        $reason = $validated['reason'] ?: 'Penyesuaian oleh Admin';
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
                    'type' => $diff > 0 ? 'bonus' : 'generation',
                    'amount' => $diff,
                    'price' => null,
                    'description' => "Penyesuaian Admin: {$reason} (" . ($diff > 0 ? "+{$diff}" : "{$diff}") . " Token)",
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
    public function support()
    {
        return view('admin.support', [
            'openCount' => Inbox::where('type', Inbox::TYPE_SUPPORT)->where('invitation_status', Inbox::SUPPORT_OPEN)->count(),
            'questions' => Inbox::where('type', Inbox::TYPE_SUPPORT)
                ->with(['user', 'workspace'])
                ->orderByRaw('CASE WHEN invitation_status = ? THEN 0 ELSE 1 END', [Inbox::SUPPORT_OPEN])
                ->latest()
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE),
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

    protected function searchTerm(Request $request): string
    {
        $search = $request->query('q');

        return is_string($search) ? mb_substr(trim($search), 0, 100) : '';
    }
}
