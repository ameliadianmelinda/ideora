<?php

namespace App\Listeners;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceTransaction;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;

/**
 * The welcome tokens are given once the email is verified, so throwaway sign-ups cannot farm them.
 * (Google sign-ups are verified on creation and get them from EnsureHasWorkspace.)
 */
class GrantWelcomeTokens
{
    public const TOKENS = 20;

    public function handle(Verified $event): void
    {
        $user = $event->user;
        if (! $user instanceof User || $user->has_received_bonus) {
            return;
        }

        // No workspace yet: EnsureHasWorkspace gives the tokens when it creates the first one
        $workspace = Workspace::where('owner_id', $user->id)->orderBy('id')->first();
        if (! $workspace) {
            return;
        }

        DB::transaction(function () use ($user, $workspace) {
            // Claim the bonus atomically so it can never be granted twice
            $claimed = User::whereKey($user->id)->where('has_received_bonus', false)->update(['has_received_bonus' => true]);
            if (! $claimed) {
                return;
            }

            Workspace::whereKey($workspace->id)->increment('tokens_balance', self::TOKENS);
            WorkspaceTransaction::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'type' => 'bonus',
                'amount' => self::TOKENS,
                'description' => 'Bonus selamat datang: email terverifikasi (+' . self::TOKENS . ' Token)',
            ]);
        });

        $user->has_received_bonus = true;
    }
}
