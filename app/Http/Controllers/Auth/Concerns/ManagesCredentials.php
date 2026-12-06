<?php

namespace App\Http\Controllers\Auth\Concerns;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shared bits of the sign-in controllers.
 */
trait ManagesCredentials
{
    /**
     * Trim the given fields (and lowercase "email") before validation. Only text is touched: anything
     * else (e.g. email[]=...) is left for the validator to reject with a normal error message.
     */
    protected function normalizeInput(Request $request, array $fields): void
    {
        $clean = [];
        foreach ($fields as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $clean[$field] = $field === 'email' ? Str::lower(trim($value)) : trim($value);
            }
        }

        $request->merge($clean);
    }

    /**
     * End the user's other sessions (database session driver), e.g. after the password changed.
     */
    protected function endOtherSessions(User $user, ?string $keepSessionId = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getAuthIdentifier())
            ->when($keepSessionId, fn ($query) => $query->where('id', '!=', $keepSessionId))
            ->delete();
    }
}
