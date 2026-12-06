<?php

namespace App\Http\Middleware;

use Closure;
use App\Listeners\GrantWelcomeTokens;
use App\Models\Workspace;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class EnsureHasWorkspace
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check()) {
            $user = Auth::user();

            // Admin accounts only use the admin panel: they never get a workspace (or welcome tokens)
            if ($user->isAdmin()) {
                return redirect()->route('admin.overview');
            }

            // Check if user has any workspaces they belong to
            if ($user->workspaces()->count() === 0) {
                // The first workspace of a verified account gets the welcome tokens. Unverified email
                // sign-ups start with 0 and get them from GrantWelcomeTokens once they verify.
                $grantBonus = ! $user->has_received_bonus && $user->hasVerifiedEmail();
                $tokens = $grantBonus ? GrantWelcomeTokens::TOKENS : 0;

                // Create a default workspace
                $workspace = Workspace::create([
                    'owner_id' => $user->id,
                    'name' => 'Personal Workspace',
                    'slug' => 'personal-workspace-' . strtolower(Str::random(4)),
                    'tokens_balance' => $tokens,
                ]);

                // Attach as owner in pivot table
                $user->workspaces()->attach($workspace->id, ['role' => 'owner']);

                // Associate user's existing projects (with null workspace_id) to this default workspace
                Project::where('user_id', $user->id)
                       ->whereNull('workspace_id')
                       ->update(['workspace_id' => $workspace->id]);

                // Set current workspace ID and mark the bonus as received when it was given
                $user->update(['current_workspace_id' => $workspace->id] + ($grantBonus ? ['has_received_bonus' => true] : []));
            } elseif (!$user->current_workspace_id) {
                // Fallback: set active to first workspace they belong to
                $firstWorkspace = $user->workspaces()->first();
                if ($firstWorkspace) {
                    $user->update([
                        'current_workspace_id' => $firstWorkspace->id
                    ]);
                }
            }
        }

        return $next($request);
    }
}
