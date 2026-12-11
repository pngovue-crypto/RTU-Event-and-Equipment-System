<?php

namespace App\Http\Middleware;

use App\Support\SystemSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceSystemMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        $settings = app(SystemSettings::class);

        if (! $settings->get('general.maintenance_mode', false)) {
            return $next($request);
        }

        if ($request->user()?->hasRole('admin') || $request->user()?->hasRole('super_admin')) {
            return $next($request);
        }

        if ($request->is('login', 'forgot-password', 'reset-password', 'reset-password/*')) {
            return $next($request);
        }

        return response()->view('errors.maintenance', [
            'announcement' => $settings->get('general.maintenance_announcement'),
        ], Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
