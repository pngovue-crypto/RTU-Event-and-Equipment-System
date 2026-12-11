<?php

namespace App\Http\Middleware;

use App\Support\SystemSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplySystemRuntimeSettings
{
    public function handle(Request $request, Closure $next): Response
    {
        $settings = app(SystemSettings::class);
        $timezone = $settings->get('general.timezone', config('app.timezone'));

        config([
            'app.timezone' => $timezone,
            'session.lifetime' => max(1, (int) $settings->get('security.session_timeout_minutes', config('session.lifetime'))),
        ]);
        date_default_timezone_set($timezone);

        return $next($request);
    }
}
