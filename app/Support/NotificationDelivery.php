<?php

namespace App\Support;

use App\Models\User;

class NotificationDelivery
{
    /**
     * @param  array<int, string>  $channels
     * @return array<int, string>
     */
    public function channels(object $notifiable, string $category, array $channels): array
    {
        if (! $notifiable instanceof User) {
            return $channels;
        }

        $preferences = app(UserPreferences::class)->forUser($notifiable)['notifications'];
        $settings = app(SystemSettings::class)->all()['notifications'];

        if (! ($preferences[$category] ?? true)) {
            return [];
        }
        if ($category === 'approval_decisions' && ! ($preferences['event_approval_notifications'] ?? true)) {
            return [];
        }

        if (in_array($category, ['pending_event_alerts', 'pending_reservation_alerts'], true)
            && ! $settings['pending_alerts_enabled']) {
            return [];
        }

        if ($category === 'upcoming_event_reminders' && ! $settings['upcoming_event_reminders_enabled']) {
            return [];
        }

        if (in_array($category, ['equipment_return_reminders', 'overdue_equipment_alerts'], true)
            && ! $settings['equipment_return_reminders_enabled']) {
            return [];
        }

        return array_values(array_filter($channels, function (string $channel) use ($preferences, $settings): bool {
            return match ($channel) {
                'mail' => $preferences['email_notifications'] && $settings['email_enabled'],
                'database' => $preferences['in_system_notifications'] && $settings['in_system_enabled'],
                default => true,
            };
        }));
    }
}
