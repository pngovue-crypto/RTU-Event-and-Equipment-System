<?php

use App\Console\Commands\CreateSystemBackup;
use App\Console\Commands\ExpireUncollectedEquipmentReservations;
use App\Http\Middleware\ApplySystemRuntimeSettings;
use App\Http\Middleware\EnforceSystemMaintenance;
use App\Http\Middleware\PermissionMiddleware;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([ExpireUncollectedEquipmentReservations::class, CreateSystemBackup::class])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies('*');
        $middleware->web(prepend: [ApplySystemRuntimeSettings::class]);
        $middleware->appendToGroup('web', EnforceSystemMaintenance::class);
        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();

            if ($user?->must_change_password) {
                return route('password.change');
            }

            return match (true) {
                $user?->hasRole('admin') => route('admin.dashboard'),
                $user?->hasRole('staff') => route('staff.dashboard'),
                $user?->hasRole('department_user') => route('department.dashboard'),
                default => '/',
            };
        });
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'password.change.required' => RequirePasswordChange::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
