<?php

namespace App\Support;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;

class SystemSettings
{
    private const DEFAULTS = [
        'general' => [
            'system_name' => 'EVENTORA',
            'institution_name' => 'Rizal Technological University',
            'description' => 'University event scheduling and equipment management.',
            'contact_information' => '',
            'timezone' => 'Asia/Manila',
            'date_format' => 'M j, Y',
            'maintenance_mode' => false,
            'maintenance_announcement' => 'The system is temporarily unavailable while maintenance is in progress.',
        ],
        'appearance' => [
            'primary_color' => '#123b79',
            'secondary_color' => '#d4a428',
            'default_theme' => 'light',
            'enabled_themes' => ['light', 'dark'],
            'logo_path' => null,
            'login_branding' => 'Integrated Event Monitoring Request, Scheduling and Equipment Management System for academic departments.',
        ],
        'notifications' => [
            'email_enabled' => true,
            'in_system_enabled' => true,
            'pending_alerts_enabled' => true,
            'upcoming_event_reminders_enabled' => true,
            'equipment_return_reminders_enabled' => true,
            'event_approval_template' => 'Your event request {reference} for {event} was {status} by MISO.',
            'reservation_template' => 'Your equipment request {reference} for {equipment} was {status}. Pickup: {starts_at}. Return: {return_at}.',
            'announcement' => '',
        ],
        'events' => [
            'categories' => EventRequestCategories::ALL,
            'minimum_advance_booking_days' => 0,
            'maximum_booking_duration_days' => 30,
            'cancellation_cutoff_hours' => 24,
            'approval_workflow' => 'miso_approval',
        ],
        'equipment' => [
            'maximum_borrowing_duration_days' => 3,
            'maximum_quantity_per_reservation' => 20,
            'maximum_active_units_per_department' => 5,
            'return_policy' => 'Return equipment to MISO by the approved deadline and wait for return acceptance.',
            'availability_rules' => 'Equipment marked for maintenance or inspection cannot be borrowed.',
            'status_options' => ['available', 'borrowed', 'reserved', 'maintenance', 'unavailable'],
        ],
        'security' => [
            'minimum_password_length' => 8,
            'require_mixed_case' => true,
            'require_numbers' => true,
            'require_symbols' => true,
            'session_timeout_minutes' => 120,
            'maximum_login_attempts' => 6,
            'account_lockout_minutes' => 1,
        ],
        'backup' => [
            'schedule_enabled' => false,
            'schedule_frequency' => 'daily',
            'schedule_time' => '02:00',
            'retention_days' => 30,
        ],
    ];

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if (! Schema::hasTable((new SystemSetting)->getTable())) {
            return self::DEFAULTS;
        }

        $stored = SystemSetting::query()->whereKey('global')->first()?->value;

        return $this->mergeSections(self::DEFAULTS, is_array($stored) ? $stored : []);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->all(), $key, $default);
    }

    public function passwordRule(): Password
    {
        $rule = Password::min((int) $this->get('security.minimum_password_length', 12));

        if ($this->get('security.require_mixed_case', true)) {
            $rule->mixedCase();
        }

        if ($this->get('security.require_numbers', true)) {
            $rule->numbers();
        }

        if ($this->get('security.require_symbols', true)) {
            $rule->symbols();
        }

        return $rule;
    }

    /**
     * @param  array<string, array<string, mixed>>  $sections
     */
    public function update(array $sections, User $actor): void
    {
        $settings = $this->mergeSections($this->all(), $sections);

        SystemSetting::query()->updateOrCreate(
            ['key' => 'global'],
            ['value' => $settings, 'updated_by' => $actor->getKey()],
        );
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
