<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Support\Facades\Schema;

class UserPreferences
{
    public const DEFAULTS = [
        'appearance' => [
            'theme' => 'system',
        ],
        'notifications' => [
            'event_request_updates' => true,
            'approval_decisions' => true,
            'equipment_reservation_updates' => true,
            'upcoming_event_reminders' => true,
            'equipment_return_reminders' => true,
            'pending_event_alerts' => true,
            'event_approval_notifications' => true,
            'pending_reservation_alerts' => true,
            'overdue_equipment_alerts' => true,
            'equipment_availability_alerts' => true,
            'email_notifications' => true,
            'in_system_notifications' => true,
        ],
        'display' => [
            'calendar_view' => 'month',
            'date_format' => 'M j, Y',
            'time_format' => '12h',
        ],
        'dashboard' => [
            'widgets' => ['stats', 'calendar', 'pending_requests', 'recent_approvals', 'equipment'],
            'quick_access' => ['events', 'equipment', 'reports'],
            'default_view' => 'overview',
        ],
    ];

    /**
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        $stored = Schema::hasTable((new UserPreference)->getTable())
            ? $user->preferences?->preferences
            : null;
        $defaults = self::DEFAULTS;
        $defaults['display']['date_format'] = app(SystemSettings::class)->get(
            'general.date_format',
            $defaults['display']['date_format'],
        );

        return $this->mergeSections($defaults, is_array($stored) ? $stored : []);
    }

    /**
     * @param  array<string, array<string, mixed>>  $sections
     * @return array<string, mixed>
     */
    public function saveForUser(User $user, array $sections): array
    {
        $preferences = $this->mergeSections($this->forUser($user), $sections);
        $user->preferences()->updateOrCreate([], ['preferences' => $preferences]);
        $user->unsetRelation('preferences');

        return $preferences;
    }

    public function effectiveTheme(User $user, SystemSettings $systemSettings): string
    {
        $theme = data_get($this->forUser($user), 'appearance.theme', 'system');
        $enabledThemes = $systemSettings->get('appearance.enabled_themes', ['light', 'dark']);
        $defaultTheme = $systemSettings->get('appearance.default_theme', 'light');

        if ($theme === 'system') {
            return $defaultTheme;
        }

        return in_array($theme, $enabledThemes, true) ? $theme : $defaultTheme;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    private function mergeSections(array $base, array $updates): array
    {
        foreach ($updates as $section => $values) {
            if (is_array($values) && is_array($base[$section] ?? null)) {
                $base[$section] = array_replace($base[$section], $values);
            } else {
                $base[$section] = $values;
            }
        }

        return $base;
    }
}
