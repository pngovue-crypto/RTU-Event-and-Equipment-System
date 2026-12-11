<?php

namespace App\Providers;

use App\Models\EquipmentConditionReport;
use App\Models\EventRequest;
use App\Support\SystemSettings;
use App\Support\UserPreferences;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer([
            'admin.layout',
            'public.layout',
            'auth.layout',
            'staff.*',
            'department.*',
        ], function (ViewInstance $view): void {
            $systemSettings = app(SystemSettings::class);
            $user = auth()->user();
            $userPreferences = $user ? app(UserPreferences::class)->forUser($user) : UserPreferences::DEFAULTS;
            $theme = $user
                ? app(UserPreferences::class)->effectiveTheme($user, $systemSettings)
                : $systemSettings->get('appearance.default_theme', 'light');

            $view->with([
                'systemSettings' => $systemSettings->all(),
                'personalPreferences' => $userPreferences,
                'activeTheme' => $theme,
            ]);
        });

        RateLimiter::for('login', function (Request $request) {
            $username = Str::lower($request->string('username')->toString());
            $settings = app(SystemSettings::class);

            return Limit::perMinutes(
                (int) $settings->get('security.account_lockout_minutes', 1),
                (int) $settings->get('security.maximum_login_attempts', 6),
            )->by(Str::transliterate($username.'|'.$request->ip()));
        });

        if (request()->header('x-forwarded-proto') === 'https') {
            URL::forceScheme('https');
        }

        View::composer('admin.layout', function (ViewInstance $view): void {
            $user = auth()->user();
            $canReviewEvents = $user?->hasPermission('events.review') ?? false;
            $isAdmin = $user?->hasRole('admin') ?? false;
            $unreadEventNotificationCount = $user?->unreadNotifications()
                ->where(function ($query): void {
                    $query->whereIn('type', [
                        'App\\Notifications\\EventAnnouncementNotification',
                        'App\\Notifications\\EventRequestDecisionNotification',
                        'App\\Notifications\\EventRequestSubmittedNotification',
                    ])
                        ->orWhereIn('data->type', [
                            'event_announcement',
                            'event_request_decision',
                            'event_request_submitted',
                        ])
                        ->orWhereNotNull('data->request_id')
                        ->orWhereNotNull('data->event_id');
                })
                ->count() ?? 0;
            $unreadEquipmentNotificationCount = $user?->unreadNotifications()
                ->where(function ($query): void {
                    $query->whereIn('type', [
                        'App\\Notifications\\EquipmentOverdueReminderNotification',
                        'App\\Notifications\\EquipmentPickupWindowNotification',
                        'App\\Notifications\\EquipmentRequestDecisionNotification',
                        'App\\Notifications\\EquipmentWorkflowNotification',
                    ])
                        ->orWhereIn('data->type', [
                            'equipment_added',
                            'equipment_condition_report',
                            'equipment_overdue_reminder',
                            'equipment_pickup_window',
                            'equipment_request_decision',
                            'equipment_request_handover',
                            'equipment_return_accepted',
                            'equipment_return_report',
                            'equipment_return_violation',
                            'equipment_schedule_adjusted',
                        ])
                        ->orWhereNotNull('data->equipment_request_id')
                        ->orWhereNotNull('data->equipment_id')
                        ->orWhereNotNull('data->equipment_condition_report_id');
                })
                ->count() ?? 0;

            $view->with([
                'headerNotifications' => $user?->notifications()->latest()->limit(8)->get() ?? collect(),
                'unreadNotificationCount' => $user?->unreadNotifications()->count() ?? 0,
                'unreadEventNotificationCount' => $unreadEventNotificationCount,
                'unreadEquipmentNotificationCount' => $unreadEquipmentNotificationCount,
                'pendingEventRequestCount' => $canReviewEvents
                    ? EventRequest::query()->where('status', 'pending')->count()
                    : 0,
                'pendingEquipmentConditionReportCount' => $isAdmin
                    ? EquipmentConditionReport::query()->where('status', 'pending')->count()
                    : 0,
            ]);
        });
    }
}
