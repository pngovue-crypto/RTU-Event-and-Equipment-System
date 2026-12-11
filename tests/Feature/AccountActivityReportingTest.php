<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\EquipmentRequest;
use App\Models\EventRequest;
use App\Models\Role;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountActivityReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_activity_and_performance_endpoints_filter_records_by_role_search_and_date(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $eventRequest = $this->makeEventRequest($departmentUser, 'Systems Week', 'approved');
        $equipment = $this->makeEquipment('Projector');
        $equipmentRequest = $this->makeEquipmentRequest($departmentUser, $equipment, 'rejected');
        $today = now()->startOfDay();

        $this->recordActivity($staff, 'Event Approved', 'Approved event request.', $today->copy()->addHours(16), $eventRequest);
        $this->recordActivity($staff, 'Equipment Request Rejected', 'Rejected equipment request.', $today->copy()->addHours(15), $equipmentRequest);
        $this->recordActivity($staff, 'Logout', 'User signed out.', $today->copy()->addHours(12));
        $this->recordActivity($staff, 'Login', 'User signed in.', $today->copy()->subDay());
        $this->recordActivity($departmentUser, 'Event Request Submitted', 'Submitted event request.', $today->copy()->addHours(10), $eventRequest);
        $this->recordActivity($departmentUser, 'Equipment Request Submitted', 'Submitted equipment request.', $today->copy()->addHours(11), $equipmentRequest);

        $staffActivity = $this->actingAs($admin)
            ->getJson(route('admin.users.activity', [
                'target' => 'staff',
                'search' => 'Morgan',
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonPath('logs.0.name', 'Morgan Staff')
            ->assertJsonPath('logs.0.account_id', 'MORGAN-STAFF')
            ->assertJsonPath('logs.0.role', 'MISO Staff')
            ->assertJsonPath('logs.0.action', 'Event Approved')
            ->assertJsonPath('logs.1.action', 'Equipment Request Rejected')
            ->assertJsonPath('logs.2.action', 'Logout');
        $staffLog = $staffActivity->json('logs.0');
        $this->assertArrayNotHasKey('description', $staffLog);
        $this->assertArrayNotHasKey('department', $staffLog);

        $staffPerformance = $this->getJson(route('admin.users.performance', [
            'target' => 'staff',
            'search' => 'Morgan',
            'from' => $today->toDateString(),
            'to' => $today->toDateString(),
        ]))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('records.0.account_id', 'MORGAN-STAFF')
            ->assertJsonPath('records.0.user_name', 'Morgan Staff')
            ->assertJsonPath('records.0.status', 'Approved')
            ->assertJsonPath('records.0.type', 'Event')
            ->assertJsonPath('records.0.record_name', 'Systems Week')
            ->assertJsonPath('records.0.department', 'ICS')
            ->assertJsonPath('records.1.status', 'Rejected')
            ->assertJsonPath('records.1.type', 'Equipment')
            ->assertJsonPath('records.1.record_name', 'Projector');

        $departmentActivity = $this->getJson(route('admin.users.activity', [
            'target' => 'department',
            'search' => 'Jordan',
        ]))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('logs.0.account_id', 'JORDAN-DEAN')
            ->assertJsonPath('logs.0.role', 'Dean')
            ->assertJsonPath('logs.0.department', 'ICS');
        $this->assertArrayHasKey('action', $departmentActivity->json('logs.0'));
        $this->assertArrayNotHasKey('description', $departmentActivity->json('logs.0'));

        $departmentPerformance = $this->getJson(route('admin.users.performance', [
            'target' => 'department',
            'search' => 'Jordan',
            'from' => $today->toDateString(),
            'to' => $today->toDateString(),
        ]))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('records.0.account_id', 'JORDAN-DEAN')
            ->assertJsonPath('records.0.user_name', 'Jordan Dean')
            ->assertJsonPath('records.0.department', 'ICS')
            ->assertJsonPath('records.0.role', 'Dean')
            ->assertJsonPath('records.0.type', 'Equipment')
            ->assertJsonPath('records.0.status', 'Rejected')
            ->assertJsonPath('records.0.record_name', 'Projector')
            ->assertJsonPath('records.1.type', 'Event')
            ->assertJsonPath('records.1.status', 'Approved')
            ->assertJsonPath('records.1.record_name', 'Systems Week');
    }

    public function test_account_management_pages_show_role_specific_activity_and_performance_columns(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();

        $staffPage = $this->actingAs($admin)
            ->get(route('admin.users.staff'))
            ->assertOk()
            ->assertSee('data-audit-target="staff"', false)
            ->assertSee('data-report-target="staff"', false)
            ->assertSee('Staff ID')
            ->assertSee('Session Duration')
            ->assertSee('<th>Status</th>', false)
            ->assertSee('<th>Event / Equipment</th>', false);
        $staffAuditTable = $this->tableHtml($staffPage->getContent(), 'account-audit-table');
        $this->assertStringNotContainsString('<th>Department</th>', $staffAuditTable);
        $this->assertStringNotContainsString('<th>Details</th>', $staffAuditTable);

        $departmentPage = $this->get(route('admin.users.departments'))
            ->assertOk()
            ->assertSee('data-audit-target="department"', false)
            ->assertSee('data-report-target="department"', false)
            ->assertSee('Dep ID')
            ->assertSee('Session Duration')
            ->assertSee('Request Type')
            ->assertSee('Date Requested')
            ->assertSee('<th>Activity</th>', false);
        $departmentAuditTable = $this->tableHtml($departmentPage->getContent(), 'account-audit-table');
        $this->assertStringNotContainsString('<th>Details</th>', $departmentAuditTable);
    }

    public function test_account_activity_endpoints_require_account_management_permission(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Restricted User', 'ICS');

        $this->actingAs($departmentUser)
            ->getJson(route('admin.users.activity', ['target' => 'staff']))
            ->assertForbidden();

        auth()->logout();
        $this->getJson(route('admin.users.performance', ['target' => 'department']))
            ->assertUnauthorized();
    }

    public function test_activity_rows_show_elapsed_time_for_paired_and_open_sessions(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $this->travelTo(now()->startOfDay()->addHours(12));
        $today = now()->startOfDay();
        $firstDevice = hash('sha256', 'first-device-session');
        $secondDevice = hash('sha256', 'second-device-session');
        $openDeviceFingerprint = hash('sha256', 'open-device-session');
        config(['session.driver' => 'database']);

        $this->recordActivity($staff, 'Login', 'User signed in.', $today->copy()->addHours(8), sessionFingerprint: $firstDevice);
        $this->recordActivity($staff, 'Logout', 'User signed out.', $today->copy()->addHours(10), sessionFingerprint: $firstDevice);
        $this->recordActivity($staff, 'Login', 'User signed in.', $today->copy()->addHours(9), sessionFingerprint: $secondDevice);
        $this->recordActivity($staff, 'Logout', 'User signed out.', $today->copy()->addHours(9)->addMinutes(45), sessionFingerprint: $secondDevice);
        $this->recordActivity($staff, 'Login', 'User signed in.', $today->copy()->addHours(11), sessionFingerprint: $openDeviceFingerprint);
        DB::table('sessions')->insert([
            'id' => 'open-device-session-id',
            'user_id' => $staff->id,
            'ip_address' => '203.0.113.21',
            'user_agent' => 'Feature test device',
            'payload' => base64_encode(serialize([
                'account_activity_session_fingerprint' => $openDeviceFingerprint,
            ])),
            'last_activity' => $today->copy()->addHours(11)->getTimestamp(),
        ]);

        $activity = $this->actingAs($admin)
            ->getJson(route('admin.users.activity', ['target' => 'staff', 'search' => 'Morgan']))
            ->assertOk()
            ->assertJsonPath('total', 5)
            ->assertJsonPath('logs.0.session_duration', 'Active · 1 hr')
            ->assertJsonPath('logs.1.session_duration', '2 hr')
            ->assertJsonPath('logs.2.session_duration', '45 min')
            ->assertJsonPath('logs.3.session_duration', '45 min')
            ->assertJsonPath('logs.4.session_duration', '2 hr');

        $this->assertArrayNotHasKey('session_fingerprint', $activity->json('logs.0'));
    }

    public function test_account_login_logout_and_request_activity_include_user_context_and_ip_address(): void
    {
        $this->seed();
        Storage::fake('local');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.17'])
            ->post(route('login.store'), [
                'username' => $departmentUser->username,
                'password' => 'StrongPass@123',
            ])
            ->assertRedirect(route('department.dashboard'));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $departmentUser->id,
            'user_name' => 'Jordan Dean',
            'role' => 'department_user',
            'department' => 'ICS',
            'action' => 'Login',
            'ip_address' => '203.0.113.17',
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.17'])
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $departmentUser->id,
            'action' => 'Logout',
            'ip_address' => '203.0.113.17',
        ]);
        $loginFingerprint = ActivityLog::query()
            ->where('user_id', $departmentUser->id)
            ->where('action', 'Login')
            ->value('session_fingerprint');
        $logoutFingerprint = ActivityLog::query()
            ->where('user_id', $departmentUser->id)
            ->where('action', 'Logout')
            ->value('session_fingerprint');
        $this->assertNotNull($loginFingerprint);
        $this->assertSame($loginFingerprint, $logoutFingerprint);

        $eventDate = now()->addDays(3)->toDateString();
        $this->actingAs($departmentUser)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.18'])
            ->post(route('event.request.store'), [
                'title' => 'Department Activity Test',
                'description' => 'A valid event request for activity tracking.',
                'category' => 'Academic',
                'venue' => 'Lecture Hall',
                'event_date' => $eventDate,
                'start_time' => '09:00',
                'end_time' => '10:00',
                'expected_participants' => 100,
                'supporting_files' => [UploadedFile::fake()->create('supporting-letter.pdf', 100, 'application/pdf')],
            ])
            ->assertRedirect(route('department.approved-events', ['date' => $eventDate]));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $departmentUser->id,
            'user_name' => 'Jordan Dean',
            'role' => 'department_user',
            'department' => 'ICS',
            'action' => 'Event Request Submitted',
            'ip_address' => '203.0.113.18',
        ]);
    }

    private function makeUser(string $roleSlug, string $name, string $department): User
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'name' => $name,
            'email' => null,
            'username' => strtolower(str_replace(' ', '-', $name)),
            'account_id' => strtoupper(str_replace(' ', '-', $name)),
            'employee_id' => strtoupper(str_replace(' ', '-', $name)),
            'role' => $roleSlug,
            'role_id' => $role->id,
            'department' => $department,
            'user_type' => $roleSlug === 'department_user' ? 'Dean' : null,
            'status' => 'active',
            'account_status' => 'active',
            'password' => Hash::make('StrongPass@123'),
            'must_change_password' => false,
        ]);
    }

    private function recordActivity(
        User $user,
        string $action,
        string $description,
        DateTimeInterface $createdAt,
        ?Model $relatedRecord = null,
        ?string $sessionFingerprint = null,
    ): void {
        $activityLog = ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'role' => $user->role,
            'department' => $user->department,
            'action' => $action,
            'description' => $description,
            'related_type' => $relatedRecord?->getMorphClass(),
            'related_id' => $relatedRecord?->getKey(),
            'session_fingerprint' => $sessionFingerprint,
            'ip_address' => '203.0.113.1',
        ]);
        $activityLog->forceFill(['created_at' => $createdAt])->save();
    }

    private function makeEventRequest(User $requester, string $title, string $status): EventRequest
    {
        return $requester->eventRequests()->create([
            'title' => $title,
            'description' => 'Department event request for performance reporting.',
            'category' => 'Academic',
            'department' => $requester->department,
            'venue' => 'Lecture Hall',
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHour(),
            'status' => $status,
        ]);
    }

    private function makeEquipment(string $name): Equipment
    {
        return Equipment::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)),
            'description' => 'Equipment request item for performance reporting.',
            'category' => 'Audio Visual',
            'availability_status' => 'available',
            'quantity' => 5,
            'is_public' => true,
        ]);
    }

    private function makeEquipmentRequest(User $requester, Equipment $equipment, string $status): EquipmentRequest
    {
        return $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => now()->addDays(2)->toDateString(),
            'purpose' => 'Equipment request for reporting test.',
            'status' => $status,
        ]);
    }

    private function tableHtml(string $page, string $tableClass): string
    {
        $tableStart = strpos($page, '<table class="data-table '.$tableClass.'">');
        $this->assertNotFalse($tableStart);
        $tableEnd = strpos($page, '</table>', $tableStart);
        $this->assertNotFalse($tableEnd);

        return substr($page, $tableStart, $tableEnd - $tableStart);
    }
}
