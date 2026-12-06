<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Admin panel only. Everyone else gets a plain 404, so the panel is not advertised.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->isAdmin(), 404);

        return $next($request);
    }
}
