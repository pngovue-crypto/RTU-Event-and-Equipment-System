<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\EquipmentRequest;
use App\Models\User;
use App\Notifications\EquipmentRequestDecisionNotification;
use App\Notifications\EventRequestDecisionNotification;
use App\Support\SystemSettings;
use App\Support\UserPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_notification_templates_are_used_for_event_and_equipment_emails(): void
    {
        $user = $this->makeUser('template-owner@example.test');
        app(SystemSettings::class)->update([
            'notifications' => [
                'event_approval_template' => '{reference}: {event} was {status}.',
                'reservation_template' => '{reference}: {equipment} was {status}; pickup {starts_at}, return {return_at}.',
            ],
        ], $user);

        $eventMail = (new EventRequestDecisionNotification(
            12,
            'Faculty Orientation',
            'ICS',
            'Main Hall',
            '2026-12-20 09:00',
            '2026-12-20 12:00',
            'approved',
            null,
        ))->toMail($user);

        $this->assertSame('EVT-012: Faculty Orientation was approved.', $eventMail->viewData['customMessage']);

        $equipmentRequest = (new EquipmentRequest)->forceFill([
            'id' => 34,
            'quantity' => 2,
            'starts_at' => '2026-12-20 09:00:00',
            'expected_return_at' => '2026-12-20 17:00:00',
        ]);
        $equipmentRequest->setRelation('equipment', (new Equipment)->forceFill(['name' => 'Projector']));
        $equipmentMail = (new EquipmentRequestDecisionNotification(
            $equipmentRequest,
            'approved',
            null,
            null,
        ))->toMail($user);

        $this->assertSame(
            'BR-0034: Projector was approved; pickup Dec 20, 2026 9:00 AM, return Dec 20, 2026 5:00 PM.',
            $equipmentMail->viewData['customMessage'],
        );
    }

    public function test_notification_channels_respect_global_and_per_user_preferences(): void
    {
        $user = $this->makeUser('notification-owner@example.test');
        $notification = new EventRequestDecisionNotification(
            12,
            'Faculty Orientation',
            'ICS',
            'Main Hall',
            '2026-12-20 09:00',
            '2026-12-20 12:00',
            'approved',
            null,
        );

        $this->assertSame(['database', 'mail'], $notification->via($user));

        app(SystemSettings::class)->update([
            'notifications' => ['email_enabled' => false],
        ], $user);
        $this->assertSame(['database'], $notification->via($user));

        app(UserPreferences::class)->saveForUser($user, [
            'notifications' => [
                'email_notifications' => false,
                'in_system_notifications' => false,
            ],
        ]);

        $this->assertSame([], $notification->via($user));
    }

    private function makeUser(string $email): User
    {
        return User::factory()->create([
            'name' => 'Settings Test User',
            'email' => $email,
            'username' => str_replace('@example.test', '', $email),
            'account_id' => strtoupper(str_replace('@example.test', '', $email)),
            'role' => 'department_user',
            'status' => 'active',
            'account_status' => 'active',
        ]);
    }
}
