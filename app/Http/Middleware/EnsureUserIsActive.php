<?php

namespace App\Http\Middleware;

use App\Exceptions\Auth\InactiveAccountException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks deactivated users on every protected route.
 *
 * Login already refuses inactive users, but a user deactivated after logging in
 * still holds a valid token. This check makes deactivation take effect at once.
 */
class EnsureUserIsActive
{
    public const ALIAS = 'active';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            throw new InactiveAccountException;
        }

        return $next($request);
    }
}
