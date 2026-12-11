<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\EquipmentRequest;
use App\Models\Event;
use App\Models\EventRequest;
use App\Models\User;
use App\Support\AccountActivityLogger;
use App\Support\SystemSettings;
use App\Support\UserPreferences;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class ProfileSettingsController extends Controller
{
    public function show(Request $request, UserPreferences $preferences, SystemSettings $systemSettings): View
    {
        $user = $request->user();
        $loginActivity = $user->activityLogs()
            ->whereIn('action', ['Login', 'Logout'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();
        $sessionManagementAvailable = $this->sessionManagementAvailable();
        $activeSessions = collect();

        if ($sessionManagementAvailable) {
            $sessionTable = config('session.table', 'sessions');
            $activeSince = now()->subMinutes(max(1, (int) config('session.lifetime', 120)))->timestamp;

            $activeSessions = DB::table($sessionTable)
                ->where('user_id', $user->getKey())
                ->where('last_activity', '>=', $activeSince)
                ->orderByDesc('last_activity')
                ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
                ->map(fn (object $session): array => [
                    'device' => Str::limit($session->user_agent ?: 'Unknown device', 100),
                    'ip_address' => $session->ip_address ?: 'Not available',
                    'last_activity' => Carbon::createFromTimestamp((int) $session->last_activity),
                    'is_current' => $session->id === $request->session()->getId(),
                ]);
        }

        $roleLabel = $user->hasRole('admin')
            ? ($user->role === 'super_admin' ? 'Super Admin' : 'Administrator')
            : ($user->hasRole('staff') ? 'MISO Staff' : 'Department User');
        $designationLabel = match (true) {
            $user->hasRole('department_user') && in_array($user->user_type, ['Faculty', 'Faculty Member'], true) => 'Faculty Member',
            $user->hasRole('department_user') && $user->user_type === 'Other Personnel' && filled($user->position) => $user->position,
            $user->hasRole('department_user') && filled($user->user_type) => $user->user_type,
            $user->hasRole('department_user') && filled($user->position) => $user->position,
            $user->hasRole('staff') => 'MISO Staff',
            default => $roleLabel,
        };
        $dashboardWidgetOptions = match (true) {
            $user->hasRole('staff') => [
                'stats' => 'Overview metrics',
                'calendar' => 'Event calendar',
                'pending_requests' => 'Pending request queues',
                'recent_approvals' => 'Recent approvals',
            ],
            $user->hasRole('department_user') => [
                'stats' => 'Request overview',
                'equipment' => 'Available equipment',
            ],
            default => [],
        };
        $quickAccessOptions = match (true) {
            $user->hasRole('staff') => array_filter([
                'events' => $user->hasPermission('events.review') ? 'Event requests' : null,
                'equipment' => $user->hasPermission('equipment.manage') ? 'Equipment requests' : null,
                'reports' => $user->hasPermission('reports.view') ? 'Reports' : null,
            ]),
            $user->hasRole('department_user') => [
                'events' => 'Approved events',
                'equipment' => 'Equipment',
            ],
            default => [],
        };
        $availableThemes = $systemSettings->get('appearance.enabled_themes', ['light', 'dark']);
        $availableThemes[] = 'system';

        return view('profile.settings', [
            'user' => $user,
            'roleLabel' => $roleLabel,
            'designationLabel' => $designationLabel,
            'loginActivity' => $loginActivity,
            'activeSessions' => $activeSessions,
            'sessionManagementAvailable' => $sessionManagementAvailable,
            'preferences' => $preferences->forUser($user),
            'availableThemes' => array_values(array_unique($availableThemes)),
            'dashboardWidgetOptions' => $dashboardWidgetOptions,
            'quickAccessOptions' => $quickAccessOptions,
            'notificationLabels' => $this->notificationPreferenceOptions($user),
        ]);
    }

    public function updatePreferences(
        Request $request,
        UserPreferences $preferences,
        SystemSettings $systemSettings,
        AccountActivityLogger $activityLogger,
    ): RedirectResponse {
        $user = $request->user();
        $enabledThemes = $systemSettings->get('appearance.enabled_themes', ['light', 'dark']);
        $availableThemes = [...$enabledThemes, 'system'];
        $dashboardWidgetOptions = match (true) {
            $user->hasRole('staff') => ['stats', 'calendar', 'pending_requests', 'recent_approvals'],
            $user->hasRole('department_user') => ['stats', 'equipment'],
            default => [],
        };
        $quickAccessOptions = match (true) {
            $user->hasRole('staff') => array_values(array_filter([
                $user->hasPermission('events.review') ? 'events' : null,
                $user->hasPermission('equipment.manage') ? 'equipment' : null,
                $user->hasPermission('reports.view') ? 'reports' : null,
            ])),
            $user->hasRole('department_user') => ['events', 'equipment'],
            default => [],
        };
        $notificationLabels = $this->notificationPreferenceOptions($user);
        $rules = [
            'theme' => ['required', Rule::in($availableThemes)],
            'notifications' => ['required', 'array:'.implode(',', array_keys($notificationLabels))],
            'calendar_view' => ['required', Rule::in(['month', 'week', 'day'])],
            'date_format' => ['required', Rule::in(['M j, Y', 'Y-m-d', 'd/m/Y', 'm/d/Y'])],
            'time_format' => ['required', Rule::in(['12h', '24h'])],
            'default_dashboard_view' => $user->hasRole('staff')
                ? ['required', Rule::in(['overview', 'calendar'])]
                : ['prohibited'],
            'dashboard_widgets' => ['nullable', 'array'],
            'dashboard_widgets.*' => [Rule::in($dashboardWidgetOptions)],
            'quick_access' => ['nullable', 'array'],
            'quick_access.*' => [Rule::in($quickAccessOptions)],
        ];
        foreach (array_keys($notificationLabels) as $key) {
            $rules['notifications.'.$key] = ['required', 'boolean'];
        }

        $validated = $request->validate($rules);
        $notificationPreferences = array_map(
            static fn (string|int|bool $enabled): bool => filter_var($enabled, FILTER_VALIDATE_BOOLEAN),
            $validated['notifications'],
        );

        $dashboardPreferences = [
            'widgets' => array_values($validated['dashboard_widgets'] ?? []),
            'quick_access' => array_values($validated['quick_access'] ?? []),
        ];
        if ($user->hasRole('staff')) {
            $dashboardPreferences['default_view'] = $validated['default_dashboard_view'];
        }

        $preferences->saveForUser($user, [
            'appearance' => ['theme' => $validated['theme']],
            'notifications' => $notificationPreferences,
            'display' => [
                'calendar_view' => $validated['calendar_view'],
                'date_format' => $validated['date_format'],
                'time_format' => $validated['time_format'],
            ],
            'dashboard' => $dashboardPreferences,
        ]);
        $activityLogger->record($request, $user, 'Preferences Updated', 'Updated personal appearance, notification, and display preferences.');

        return redirect()->route('profile.settings')->with('toast', 'Settings and preferences saved.');
    }

    public function update(Request $request, AccountActivityLogger $activityLogger): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
            'contact_number' => ['nullable', 'string', 'max:30'],
        ]);

        $user->update($validated);
        $activityLogger->record($request, $user, 'Profile Updated', 'Updated personal profile information.');

        return redirect()->route('profile.settings')->with('toast', 'Profile information updated.');
    }

    public function storePhoto(Request $request, AccountActivityLogger $activityLogger): RedirectResponse
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $user = $request->user();
        $photoPath = $request->file('photo')->store('profile-photos', 'public');

        if (! is_string($photoPath)) {
            return back()->withErrors(['photo' => 'The profile photo could not be saved. Please try again.']);
        }

        $oldPhotoPath = $user->profile_photo_path;
        $user->forceFill(['profile_photo_path' => $photoPath])->save();
        $this->deleteStoredPhoto($oldPhotoPath);
        $activityLogger->record($request, $user, 'Profile Picture Changed', 'Updated the profile picture.');

        return redirect()->route('profile.settings')->with('toast', 'Profile picture updated.');
    }

    public function destroyPhoto(Request $request, AccountActivityLogger $activityLogger): RedirectResponse
    {
        $user = $request->user();
        $oldPhotoPath = $user->profile_photo_path;
        $user->forceFill(['profile_photo_path' => null])->save();
        $this->deleteStoredPhoto($oldPhotoPath);
        $activityLogger->record($request, $user, 'Profile Picture Removed', 'Removed the profile picture.');

        return redirect()->route('profile.settings')->with('toast', 'Profile picture removed.');
    }

    public function activityLogs(Request $request): View|JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $user = $request->user();
        $query = $user->activityLogs()->with('related');

        if (! empty($filters['search'])) {
            $searchPattern = '%'.trim($filters['search']).'%';
            $query->where(function (Builder $query) use ($searchPattern): void {
                $query->where('action', 'like', $searchPattern)
                    ->orWhere('description', 'like', $searchPattern)
                    ->orWhereHasMorph('related', [EventRequest::class], function (Builder $relatedQuery) use ($searchPattern): void {
                        $relatedQuery->where('title', 'like', $searchPattern)
                            ->orWhereHas('event', fn (Builder $eventQuery) => $eventQuery->where('title', 'like', $searchPattern));
                    })
                    ->orWhereHasMorph('related', [Event::class], fn (Builder $relatedQuery) => $relatedQuery->where('title', 'like', $searchPattern))
                    ->orWhereHasMorph('related', [EquipmentRequest::class], fn (Builder $relatedQuery) => $relatedQuery->whereHas(
                        'equipment',
                        fn (Builder $equipmentQuery) => $equipmentQuery->where('name', 'like', $searchPattern),
                    ))
                    ->orWhereHasMorph('related', [Equipment::class], fn (Builder $relatedQuery) => $relatedQuery->where('name', 'like', $searchPattern));
            });
        }

        if (! empty($filters['category'])) {
            $query->where('action', $filters['category']);
        }

        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        $logs = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $logs->getCollection()->loadMorph('related', [
            EventRequest::class => ['event'],
            EquipmentRequest::class => ['equipment'],
        ]);
        $logs->getCollection()->each(function (ActivityLog $log): void {
            $log->setAttribute('related_label', $this->relatedLabel($log));
        });

        $categories = $user->activityLogs()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $logs->getCollection()->map(fn (ActivityLog $log): array => [
                    'description' => $log->description ?: $log->action,
                    'action' => $log->action,
                    'date' => $log->created_at->format('M j, Y'),
                    'time' => $log->created_at->format('g:i A'),
                    'datetime' => $log->created_at->toIso8601String(),
                    'related' => $log->related_label,
                ])->values(),
                'pagination' => [
                    'current_page' => $logs->currentPage(),
                    'last_page' => $logs->lastPage(),
                    'total' => $logs->total(),
                    'from' => $logs->firstItem(),
                    'to' => $logs->lastItem(),
                ],
                'categories' => $categories,
            ]);
        }

        return view('profile.activity-logs', [
            'logs' => $logs,
            'categories' => $categories,
            'filters' => $filters,
        ]);
    }

    public function logoutAllDevices(Request $request, AccountActivityLogger $activityLogger): RedirectResponse
    {
        abort_unless($this->sessionManagementAvailable(), 404);

        $request->validate([
            'logout_all_current_password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        $activityLogger->record($request, $user, 'Logout', 'User signed out of all active devices.');

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->delete();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been signed out from all devices.');
    }

    private function sessionManagementAvailable(): bool
    {
        return config('session.driver') === 'database'
            && Schema::hasTable(config('session.table', 'sessions'));
    }

    /**
     * @return array<string, string>
     */
    private function notificationPreferenceOptions(User $user): array
    {
        $commonOptions = [
            'event_request_updates' => 'Event request updates',
            'approval_decisions' => 'Approved / rejected requests',
            'equipment_reservation_updates' => 'Equipment reservation updates',
            'upcoming_event_reminders' => 'Upcoming event reminders',
            'equipment_return_reminders' => 'Equipment return reminders',
            'email_notifications' => 'Email notifications',
            'in_system_notifications' => 'In-system notifications',
        ];

        if (! $user->hasRole('staff')) {
            return $commonOptions;
        }

        return [
            ...array_slice($commonOptions, 0, 5, true),
            'pending_event_alerts' => 'Pending event request alerts',
            'event_approval_notifications' => 'Event approval notifications',
            'pending_reservation_alerts' => 'Pending reservation alerts',
            'overdue_equipment_alerts' => 'Overdue equipment alerts',
            'equipment_availability_alerts' => 'Equipment availability alerts',
            ...array_slice($commonOptions, 5, null, true),
        ];
    }

    private function relatedLabel(ActivityLog $log): ?string
    {
        $related = $log->related;

        $label = match (true) {
            $related instanceof EventRequest => $related->event?->title ?? $related->title,
            $related instanceof Event => $related->title,
            $related instanceof EquipmentRequest => $related->equipment?->name,
            $related instanceof Equipment => $related->name,
            default => null,
        };

        if ($label === null) {
            return null;
        }

        $kind = $related instanceof EventRequest || $related instanceof Event ? 'Event' : 'Equipment';

        return $kind.' · '.$label;
    }

    private function deleteStoredPhoto(?string $photoPath): void
    {
        if ($photoPath !== null && ! Storage::disk('public')->delete($photoPath)) {
            report(new RuntimeException('Unable to remove a replaced profile photo from public storage.'));
        }
    }
}
