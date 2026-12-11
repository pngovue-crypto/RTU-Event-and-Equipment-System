<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\Event;
use App\Models\Role;
use App\Models\SystemBackup;
use App\Models\User;
use App\Notifications\EquipmentWorkflowNotification;
use App\Notifications\EventRequestSubmittedNotification;
use App\Support\SystemSettings;
use App\Support\UserPreferences;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_department_users_and_admins_can_open_the_shared_profile_settings_page(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean');
        $admin = $this->makeUser('admin', 'Taylor Administrator');

        $this->actingAs($staff)
            ->get(route('profile.settings'))
            ->assertOk()
            ->assertSee('Profile Settings')
            ->assertSee('My Activity Logs')
            ->assertSee('Change Password')
            ->assertSee('data-profile-activity-dialog', false)
            ->assertSee('data-profile-sessions-dialog', false)
            ->assertSee('data-nav-logout-dialog', false)
            ->assertSee(route('profile.activity-logs'), false);

        $this->actingAs($departmentUser)
            ->get(route('profile.settings'))
            ->assertOk()
            ->assertSee('Department User')
            ->assertSee('ICS')
            ->assertSee('Dean')
            ->assertSee('Personal Information')
            ->assertDontSee('Pending reservation alerts');

        $this->actingAs($admin)
            ->get(route('profile.settings'))
            ->assertOk()
            ->assertSee('Administrator')
            ->assertSee('Account Security');
    }

    public function test_personal_preferences_are_saved_per_user_and_department_users_cannot_save_staff_widgets(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean');
        $staff->update(['role_id' => Role::where('slug', 'staff')->value('id')]);
        $departmentUser->update(['role_id' => Role::where('slug', 'department_user')->value('id')]);
        $payload = $this->preferencesPayload(['stats', 'calendar'], ['events', 'equipment']);

        $this->actingAs($staff)
            ->put(route('profile.preferences.update'), $payload)
            ->assertRedirectToRoute('profile.settings')
            ->assertSessionHas('toast', 'Settings and preferences saved.');

        $this->assertSame('dark', app(UserPreferences::class)->forUser($staff)['appearance']['theme']);
        $this->assertSame(['stats', 'calendar'], app(UserPreferences::class)->forUser($staff)['dashboard']['widgets']);
        $this->assertSame('calendar', app(UserPreferences::class)->forUser($staff)['dashboard']['default_view']);
        $this->assertDatabaseMissing('user_preferences', ['user_id' => $departmentUser->id]);
        $this->get(route('profile.settings'))
            ->assertOk()
            ->assertSee('data-app-theme="dark"', false);

        $departmentPayload = $payload;
        unset($departmentPayload['default_dashboard_view']);
        foreach ([
            'pending_event_alerts',
            'event_approval_notifications',
            'pending_reservation_alerts',
            'overdue_equipment_alerts',
            'equipment_availability_alerts',
        ] as $staffOnlyNotification) {
            unset($departmentPayload['notifications'][$staffOnlyNotification]);
        }

        $this->actingAs($departmentUser)
            ->from(route('profile.settings'))
            ->put(route('profile.preferences.update'), array_replace($departmentPayload, [
                'dashboard_widgets' => ['pending_requests'],
            ]))
            ->assertRedirect(route('profile.settings'))
            ->assertSessionHasErrors(['dashboard_widgets.0']);

        $this->assertDatabaseMissing('user_preferences', ['user_id' => $departmentUser->id]);

        $this->put(route('profile.preferences.update'), array_replace($departmentPayload, [
            'dashboard_widgets' => [],
            'quick_access' => [],
        ]))->assertRedirectToRoute('profile.settings');

        $this->assertSame([], app(UserPreferences::class)->forUser($departmentUser)['dashboard']['widgets']);
        $this->assertSame([], app(UserPreferences::class)->forUser($departmentUser)['dashboard']['quick_access']);
        $this->get(route('department.dashboard'))
            ->assertOk()
            ->assertDontSee('id="request-stats"', false)
            ->assertDontSee('department-equipment-panel');
    }

    public function test_staff_dashboard_preferences_hide_disabled_widgets_and_set_calendar_first(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $staff->update(['role_id' => Role::where('slug', 'staff')->value('id')]);

        $this->actingAs($staff)
            ->put(route('profile.preferences.update'), $this->preferencesPayload(['stats', 'calendar'], ['events']))
            ->assertRedirectToRoute('profile.settings');

        $this->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('data-default-dashboard-view="calendar"', false)
            ->assertSee('data-calendar-widget', false)
            ->assertDontSee('staff-dashboard-approvals');
    }

    public function test_only_administrators_can_change_global_system_settings(): void
    {
        $this->seed();
        $admin = $this->makeUser('admin', 'Taylor Administrator');
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $admin->update(['role_id' => Role::where('slug', 'admin')->value('id')]);
        $payload = $this->systemSettingsPayload();

        $this->actingAs($staff)
            ->put(route('admin.settings.update'), $payload)
            ->assertForbidden();

        $this->assertDatabaseMissing('system_settings', ['key' => 'global']);

        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('Appearance & Branding')
            ->assertSee('data-restore-original-theme', false)
            ->assertSee('system-settings-submit', false)
            ->assertDontSee('System logo')
            ->assertDontSee('name="appearance[logo]"', false)
            ->assertDontSee('Login page branding')
            ->assertDontSee('name="appearance[login_branding]"', false)
            ->assertDontSee('General System Settings')
            ->assertDontSee('Notification Management')
            ->assertDontSee('Event Configuration')
            ->assertDontSee('Equipment Configuration')
            ->assertDontSee('Security & Access Control')
            ->assertDontSee('id="general"', false)
            ->assertDontSee('id="notifications"', false)
            ->assertDontSee('id="events"', false)
            ->assertDontSee('id="equipment"', false)
            ->assertDontSee('id="security"', false)
            ->assertDontSee('name="general[system_name]"', false)
            ->assertDontSee('name="notifications[email_enabled]"', false)
            ->assertDontSee('name="events[categories][]"', false)
            ->assertDontSee('name="equipment[maximum_borrowing_duration_days]"', false)
            ->assertDontSee('name="security[minimum_password_length]"', false)
            ->assertSee('Audit Logs')
            ->assertSee('data-activity-logs-open', false)
            ->assertSee('data-activity-logs-previous', false)
            ->assertSee('data-activity-logs-next', false)
            ->assertSee('Backup & Data Management')
            ->assertSee('System Maintenance')
            ->assertDontSee('User & Role Management')
            ->assertSee('Create Database Backup Now')
            ->assertSee('EVENT<span>ORA</span>', false);

        app(SystemSettings::class)->update([
            'general' => ['system_name' => 'Legacy System'],
            'notifications' => ['email_enabled' => false],
            'events' => ['categories' => ['Legacy Category']],
            'equipment' => ['maximum_borrowing_duration_days' => 9],
            'security' => ['minimum_password_length' => 16],
        ], $admin);

        $this->put(route('admin.settings.update'), $payload)
            ->assertRedirect()
            ->assertSessionHas('toast', 'System settings saved successfully.');

        $this->assertSame('Legacy System', app(SystemSettings::class)->get('general.system_name'));
        $this->assertFalse(app(SystemSettings::class)->get('notifications.email_enabled'));
        $this->assertSame(['Legacy Category'], app(SystemSettings::class)->get('events.categories'));
        $this->assertSame(9, app(SystemSettings::class)->get('equipment.maximum_borrowing_duration_days'));
        $this->assertSame(16, app(SystemSettings::class)->get('security.minimum_password_length'));
        $this->assertSame('#123456', app(SystemSettings::class)->get('appearance.primary_color'));
        $this->assertSame('M j, Y', app(UserPreferences::class)->forUser($staff)['display']['date_format']);
        $this->assertDatabaseHas('system_settings', ['key' => 'global', 'updated_by' => $admin->id]);
    }

    public function test_activity_logs_are_available_in_a_paginated_system_settings_modal(): void
    {
        $this->seed();
        $admin = $this->makeUser('admin', 'Taylor Administrator');
        $admin->update(['role_id' => Role::where('slug', 'admin')->value('id')]);
        ActivityLog::query()->delete();

        foreach (range(1, 11) as $index) {
            $this->recordActivity($admin, 'Audit '.$index, 'Activity description '.$index);
        }

        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('data-activity-logs-open', false)
            ->assertSee('data-system-activity-logs-modal', false)
            ->assertSee('data-endpoint="'.route('admin.activity-logs.modal').'"', false);

        $this->getJson(route('admin.activity-logs.modal', ['page' => 1]))
            ->assertOk()
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('total', 11)
            ->assertJsonCount(10, 'logs')
            ->assertJsonPath('logs.0.action', 'Audit 11');

        $this->getJson(route('admin.activity-logs.modal', ['page' => 2]))
            ->assertOk()
            ->assertJsonPath('current_page', 2)
            ->assertJsonCount(1, 'logs')
            ->assertJsonPath('logs.0.action', 'Audit 1');

        $departmentUser = $this->makeUser('department_user', 'Jordan Dean');
        $this->actingAs($departmentUser)
            ->getJson(route('admin.activity-logs.modal'))
            ->assertForbidden();
    }

    public function test_maintenance_mode_blocks_users_but_preserves_login_and_administrator_access(): void
    {
        $this->seed();
        $admin = $this->makeUser('admin', 'Taylor Administrator');
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $admin->update(['role_id' => Role::where('slug', 'admin')->value('id')]);
        app(SystemSettings::class)->update([
            'general' => [
                'maintenance_mode' => true,
                'maintenance_announcement' => 'Scheduled maintenance.',
            ],
        ], $admin);

        $this->get(route('login'))->assertOk();

        $this->actingAs($staff)
            ->get(route('staff.dashboard'))
            ->assertServiceUnavailable()
            ->assertSeeText('Scheduled maintenance.');

        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk();
    }

    public function test_backup_download_and_restore_are_admin_only_and_restore_requires_password_confirmation(): void
    {
        $this->seed();
        Storage::fake('local');
        $admin = $this->makeUser('admin', 'Taylor Administrator');
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $admin->update(['role_id' => Role::where('slug', 'admin')->value('id')]);
        $backupPath = 'admin-backups/backup-test.sql';
        Storage::disk('local')->put($backupPath, 'backup contents');
        $backup = SystemBackup::query()->create([
            'filename' => $backupPath,
            'status' => 'completed',
            'size_bytes' => 16,
            'created_by' => $admin->id,
            'completed_at' => now(),
        ]);

        $this->actingAs($staff)
            ->get(route('admin.settings.backups.download', $backup))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.settings.backups.download', $backup))
            ->assertOk();

        $this->actingAs($admin)
            ->from(route('admin.settings'))
            ->post(route('admin.settings.backups.restore', $backup), [
                'confirmation' => 'RESTORE',
                'password' => 'not-the-current-password',
            ])
            ->assertRedirect(route('admin.settings'))
            ->assertSessionHasErrors(['password']);

        Storage::disk('local')->assertExists($backupPath);
        $this->assertDatabaseHas('system_backups', [
            'id' => $backup->id,
            'status' => 'completed',
        ]);
    }

    public function test_navigation_shows_event_and_equipment_unread_counts_for_each_role(): void
    {
        $this->seed();

        foreach (['admin', 'staff', 'department_user'] as $roleSlug) {
            $user = $this->makeUser($roleSlug, $roleSlug.' Navigation User');
            $user->update(['role_id' => Role::where('slug', $roleSlug)->value('id')]);
            $user->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => EventRequestSubmittedNotification::class,
                'data' => ['request_id' => 17, 'message' => 'Event notification.'],
            ]);
            $user->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => EquipmentWorkflowNotification::class,
                'data' => [
                    'type' => 'equipment_return_accepted',
                    'equipment_request_id' => 29,
                    'message' => 'Equipment notification.',
                ],
            ]);

            $this->actingAs($user)
                ->get(route('profile.settings'))
                ->assertOk()
                ->assertSee('1 unread event updates')
                ->assertSee('1 new equipment updates')
                ->assertSee('2 unread notifications');
        }
    }

    public function test_profile_update_changes_only_permitted_personal_fields(): void
    {
        $this->seed();
        $user = $this->makeUser('department_user', 'Jordan Dean');

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Jordan Updated',
                'email' => 'jordan.updated@example.test',
                'contact_number' => '09181234567',
                'role' => 'admin',
                'department' => 'MISO',
                'position' => 'Administrator',
            ])
            ->assertRedirectToRoute('profile.settings')
            ->assertSessionHas('toast', 'Profile information updated.');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Jordan Updated',
            'email' => 'jordan.updated@example.test',
            'contact_number' => '09181234567',
            'role' => 'department_user',
            'department' => 'ICS',
            'position' => 'Dean',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'user_name' => 'Jordan Updated',
            'action' => 'Profile Updated',
        ]);
    }

    public function test_profile_photo_can_be_replaced_previewed_and_removed(): void
    {
        $this->seed();
        Storage::fake('public');
        $user = $this->makeUser('staff', 'Morgan Staff');
        $oldPhotoPath = 'profile-photos/old-photo.png';
        Storage::disk('public')->put($oldPhotoPath, 'old photo');
        $user->forceFill(['profile_photo_path' => $oldPhotoPath])->save();

        $this->actingAs($user)
            ->post(route('profile.photo.store'), [
                'photo' => UploadedFile::fake()->image('new-photo.png'),
            ])
            ->assertRedirectToRoute('profile.settings')
            ->assertSessionHas('toast', 'Profile picture updated.');

        $newPhotoPath = $user->fresh()->profile_photo_path;
        $this->assertNotSame($oldPhotoPath, $newPhotoPath);
        Storage::disk('public')->assertExists($newPhotoPath);
        Storage::disk('public')->assertMissing($oldPhotoPath);
        $this->get(route('profile.settings'))
            ->assertOk()
            ->assertSee($user->fresh()->profilePhotoUrl(), false);

        $this->delete(route('profile.photo.destroy'))
            ->assertRedirectToRoute('profile.settings')
            ->assertSessionHas('toast', 'Profile picture removed.');

        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('public')->assertMissing($newPhotoPath);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'Profile Picture Changed',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'Profile Picture Removed',
        ]);
    }

    public function test_profile_photo_upload_rejects_files_over_four_megabytes(): void
    {
        $this->seed();
        Storage::fake('public');
        $user = $this->makeUser('staff', 'Morgan Staff');

        $this->actingAs($user)
            ->from(route('profile.settings'))
            ->post(route('profile.photo.store'), [
                'photo' => UploadedFile::fake()->image('oversized.png')->size(4097),
            ])
            ->assertRedirect(route('profile.settings'))
            ->assertSessionHasErrors(['photo']);

        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('public')->assertEmpty();
    }

    public function test_activity_logs_are_user_scoped_and_can_be_filtered_for_both_roles(): void
    {
        $this->seed();

        foreach (['staff', 'department_user'] as $role) {
            $owner = $this->makeUser($role, $role.' Owner');
            $other = $this->makeUser('department_user', $role.' Other');
            $activityDate = now();
            $this->recordActivity($owner, 'Login', $role.' owner activity', $activityDate);
            $this->recordActivity($owner, 'Profile Updated', $role.' excluded category', $activityDate);
            $this->recordActivity($other, 'Login', $role.' other user activity', $activityDate);

            $this->actingAs($owner)
                ->get(route('profile.activity-logs', [
                    'user_id' => $other->id,
                    'search' => $role.' owner activity',
                    'category' => 'Login',
                    'from' => $activityDate->toDateString(),
                    'to' => $activityDate->toDateString(),
                ]))
                ->assertOk()
                ->assertSeeText($role.' owner activity')
                ->assertDontSeeText($role.' other user activity')
                ->assertDontSeeText($role.' excluded category');
        }
    }

    public function test_activity_log_json_is_user_scoped_and_paginated(): void
    {
        $this->seed();
        $owner = $this->makeUser('staff', 'Morgan Staff');
        $other = $this->makeUser('department_user', 'Jordan Dean');

        for ($index = 1; $index <= 16; $index++) {
            $this->recordActivity($owner, 'Login', 'Owner activity '.$index);
        }
        $this->recordActivity($other, 'Login', 'Private other-user activity');

        $response = $this->actingAs($owner)
            ->getJson(route('profile.activity-logs', ['user_id' => $other->id]));

        $response->assertOk()
            ->assertJsonPath('pagination.total', 16)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('data.0.action', 'Login')
            ->assertJsonPath('categories.0', 'Login');
        $this->assertCount(15, $response->json('data'));
        $this->assertStringNotContainsString('Private other-user activity', $response->getContent());

        $this->getJson(route('profile.activity-logs', ['user_id' => $other->id, 'page' => 2]))
            ->assertOk()
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.total', 16);
    }

    public function test_activity_log_descriptions_are_escaped_in_the_page(): void
    {
        $this->seed();
        $user = $this->makeUser('staff', 'Morgan Staff');
        $this->recordActivity($user, 'Profile Updated', '<script>alert("unsafe")</script>');

        $this->actingAs($user)
            ->get(route('profile.activity-logs', ['search' => 'unsafe']))
            ->assertOk()
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert("unsafe")</script>', false);
    }

    public function test_activity_logs_show_related_event_and_equipment_names(): void
    {
        $this->seed();
        $user = $this->makeUser('department_user', 'Jordan Dean');
        $event = Event::factory()->create(['title' => 'Campus Open House']);
        $equipment = Equipment::factory()->create(['name' => 'Portable Projector']);
        $this->recordActivity($user, 'Event Request Submitted', 'Submitted an event request.', relatedRecord: $event);
        $this->recordActivity($user, 'Equipment Request Submitted', 'Submitted an equipment request.', relatedRecord: $equipment);

        $this->actingAs($user)
            ->get(route('profile.activity-logs', ['search' => 'Campus Open House']))
            ->assertOk()
            ->assertSeeText('Event · Campus Open House')
            ->assertDontSeeText('Equipment · Portable Projector');

        $this->get(route('profile.activity-logs', ['search' => 'Portable Projector']))
            ->assertOk()
            ->assertSeeText('Equipment · Portable Projector');
    }

    public function test_password_change_requires_the_current_password_and_records_the_change(): void
    {
        $this->seed();
        $user = $this->makeUser('staff', 'Morgan Staff');

        $this->actingAs($user)
            ->from(route('profile.settings'))
            ->put(route('password.change.update'), [
                'current_password' => 'WrongPassword!123',
                'password' => 'NewPassword!456',
                'password_confirmation' => 'NewPassword!456',
            ])
            ->assertRedirect(route('profile.settings'))
            ->assertSessionHasErrors(['current_password']);

        $this->assertTrue(Hash::check('OldPassword!123', $user->fresh()->password));

        $this->put(route('password.change.update'), [
            'current_password' => 'OldPassword!123',
            'password' => 'NewPassword!456',
            'password_confirmation' => 'NewPassword!456',
        ])
            ->assertRedirectToRoute('profile.settings')
            ->assertSessionHas('toast', 'Password changed successfully.')
            ->assertSessionHas('open_login_sessions', true);

        $this->assertTrue(Hash::check('NewPassword!456', $user->fresh()->password));
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'Password Changed',
        ]);
    }

    public function test_login_and_logout_activity_is_recorded_for_admin_accounts(): void
    {
        $this->seed();
        $admin = $this->makeUser('admin', 'MISO Administrator');

        $this->post(route('login.store'), [
            'username' => $admin->username,
            'password' => 'OldPassword!123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'Login',
        ]);

        $this->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'Logout',
        ]);
    }

    public function test_public_login_entry_records_logout_for_an_authenticated_user(): void
    {
        $this->seed();
        $user = $this->makeUser('department_user', 'Jordan Dean');

        $this->actingAs($user)
            ->post(route('login.start'))
            ->assertRedirectToRoute('login');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'Logout',
            'description' => 'User signed out.',
        ]);
    }

    public function test_signing_out_all_devices_requires_password_and_removes_only_the_users_sessions(): void
    {
        $this->seed();
        config(['session.driver' => 'database']);
        $user = $this->makeUser('department_user', 'Jordan Dean');
        $otherUser = $this->makeUser('staff', 'Morgan Staff');
        $sessionRows = [
            [
                'id' => 'profile-session-current',
                'user_id' => $user->id,
                'ip_address' => '203.0.113.11',
                'user_agent' => 'Current device',
                'payload' => base64_encode(serialize([])),
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'profile-session-other',
                'user_id' => $user->id,
                'ip_address' => '203.0.113.12',
                'user_agent' => 'Other device',
                'payload' => base64_encode(serialize([])),
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'profile-session-unrelated',
                'user_id' => $otherUser->id,
                'ip_address' => '203.0.113.13',
                'user_agent' => 'Unrelated account',
                'payload' => base64_encode(serialize([])),
                'last_activity' => now()->timestamp,
            ],
        ];
        DB::table('sessions')->insert($sessionRows);

        $this->actingAs($user)
            ->get(route('profile.settings'))
            ->assertOk()
            ->assertSee('Current device')
            ->assertDontSee('Unrelated account');

        $this->from(route('profile.settings'))
            ->post(route('profile.sessions.destroy'), [
                'logout_all_current_password' => 'WrongPassword!123',
            ])
            ->assertRedirect(route('profile.settings'))
            ->assertSessionHasErrors(['logout_all_current_password']);

        $this->assertDatabaseHas('sessions', ['id' => 'profile-session-current']);

        $this->post(route('profile.sessions.destroy'), [
            'logout_all_current_password' => 'OldPassword!123',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'You have been signed out from all devices.');

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'profile-session-unrelated']);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'Logout',
            'description' => 'User signed out of all active devices.',
        ]);
    }

    public function test_guests_are_redirected_from_profile_settings_and_activity_logs(): void
    {
        $this->get(route('profile.settings'))
            ->assertRedirect(route('login'));

        $this->get(route('profile.activity-logs'))
            ->assertRedirect(route('login'));
    }

    public function test_login_page_contains_the_cursor_following_illustration(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('EVENT<span>ORA</span>', false)
            ->assertSee('data-login-illustration', false)
            ->assertSee('data-login-pupil', false);
    }

    public function test_admin_settings_remain_in_navigation_without_back_links_on_other_pages(): void
    {
        $this->seed();
        $admin = $this->makeUser('admin', 'Taylor Administrator');
        $admin->update(['role_id' => Role::where('slug', 'admin')->value('id')]);
        $this->actingAs($admin);

        foreach ([
            'admin.users.admins',
            'admin.users.staff',
            'admin.users.departments',
            'admin.roles.index',
            'admin.equipment',
            'admin.activity-logs',
        ] as $routeName) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertSeeText('System Settings')
                ->assertDontSeeText('Back to System Settings');
        }
    }

    private function makeUser(string $role, string $name): User
    {
        $username = strtolower(str_replace(' ', '-', $name));

        return User::factory()->create([
            'name' => $name,
            'email' => $username.'@example.test',
            'username' => $username,
            'account_id' => strtoupper($username),
            'role' => $role,
            'status' => 'active',
            'account_status' => 'active',
            'department' => $role === 'department_user' ? 'ICS' : 'MISO',
            'position' => $role === 'department_user' ? 'Dean' : 'Staff Member',
            'contact_number' => '09181234567',
            'password' => 'OldPassword!123',
        ]);
    }

    /**
     * @param  array<int, string>  $widgets
     * @param  array<int, string>  $quickAccess
     * @return array<string, mixed>
     */
    private function preferencesPayload(array $widgets, array $quickAccess): array
    {
        return [
            'theme' => 'dark',
            'notifications' => [
                'event_request_updates' => true,
                'approval_decisions' => true,
                'equipment_reservation_updates' => true,
                'upcoming_event_reminders' => true,
                'equipment_return_reminders' => true,
                'email_notifications' => true,
                'in_system_notifications' => true,
                'pending_event_alerts' => true,
                'event_approval_notifications' => true,
                'pending_reservation_alerts' => true,
                'overdue_equipment_alerts' => true,
                'equipment_availability_alerts' => true,
            ],
            'calendar_view' => 'week',
            'date_format' => 'Y-m-d',
            'time_format' => '24h',
            'default_dashboard_view' => 'calendar',
            'dashboard_widgets' => $widgets,
            'quick_access' => $quickAccess,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function systemSettingsPayload(): array
    {
        return [
            'appearance' => [
                'primary_color' => '#123456',
                'secondary_color' => '#654321',
                'default_theme' => 'dark',
                'enabled_themes' => ['light', 'dark'],
            ],
            'backup' => [
                'schedule_enabled' => false,
                'schedule_frequency' => 'daily',
                'schedule_time' => '02:00',
                'retention_days' => 30,
            ],
        ];
    }

    private function recordActivity(
        User $user,
        string $action,
        string $description,
        ?DateTimeInterface $createdAt = null,
        ?Model $relatedRecord = null,
    ): ActivityLog {
        return $user->activityLogs()->create([
            'user_name' => $user->name,
            'role' => $user->role,
            'action' => $action,
            'description' => $description,
            'created_at' => $createdAt ?? now(),
            'related_type' => $relatedRecord?->getMorphClass(),
            'related_id' => $relatedRecord?->getKey(),
        ]);
    }
}
