<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PermissionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        $hasPermission = $user !== null && collect($permissions)
            ->contains(fn (string $permission): bool => $user->hasPermission($permission));

        abort_unless($hasPermission, 403);

        return $next($request);
    }
}
