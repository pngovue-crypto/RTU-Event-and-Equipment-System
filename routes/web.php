<?php

use App\Http\Controllers\Admin\AccountImportController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EventRequestReportController as AdminEventRequestReportController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\RoleManagementController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserImportController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\Department\DashboardController as DepartmentDashboardController;
use App\Http\Controllers\EquipmentRequestController;
use App\Http\Controllers\EventRequestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Public\EquipmentController;
use App\Http\Controllers\Public\EventController;
use App\Http\Controllers\Staff\DashboardController as StaffDashboardController;
use App\Http\Controllers\Staff\EventRequestReportController as StaffEventRequestReportController;
use App\Http\Controllers\Staff\RequestProcessingController;
use App\Models\Equipment;
use App\Models\Event;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $upcomingEvents = Event::publicApproved()
        ->where('starts_at', '>=', now())
        ->orderBy('starts_at')
        ->limit(6)
        ->get();

    $availableEquipment = Equipment::publicAvailable()
        ->where('quantity', '>', 0)
        ->where('availability_status', '!=', 'unavailable')
        ->orderBy('name')
        ->limit(4)
        ->get();

    return view('welcome', [
        'upcomingEvents' => $upcomingEvents,
        'availableEquipment' => $availableEquipment,
    ]);
});

Route::get('/events', [EventController::class, 'index'])->name('events.index');
Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');

Route::get('/equipment', [EquipmentController::class, 'index'])->name('equipment.index');
Route::get('/equipment/{equipment}', [EquipmentController::class, 'show'])->name('equipment.show');

Route::middleware(['auth', 'password.change.required', 'permission:requests.submit'])->group(function () {
    Route::get('/event-request', [EventRequestController::class, 'create'])
        ->name('event.request.create');
    Route::get('/event-request/availability', [EventRequestController::class, 'availability'])
        ->name('event.request.availability');
    Route::post('/event-request', [EventRequestController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('event.request.store');

    Route::get('/equipment/{equipment}/request', [EquipmentRequestController::class, 'create'])
        ->name('equipment.request.create');
    Route::post('/equipment/{equipment}/request', [EquipmentRequestController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('equipment.request.store');
});

Route::middleware(['auth', 'password.change.required', 'role:super_admin,admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->middleware('permission:admin.dashboard.view')->name('dashboard');
    Route::get('/dashboard/calendar-events', [DashboardController::class, 'calendarEvents'])->middleware('permission:admin.dashboard.view')->name('dashboard.calendar-events');
    Route::get('/approved-events', [CalendarController::class, 'approvedEvents'])->middleware('permission:admin.dashboard.view')->name('approved-events');
    Route::get('/event-request-reports', [AdminEventRequestReportController::class, 'index'])->middleware('permission:reports.view')->name('event-request-reports');
    Route::get('/event-request-reports/export', [AdminEventRequestReportController::class, 'export'])->middleware('permission:reports.view')->name('event-request-reports.export');
    Route::middleware('permission:accounts.manage')->group(function () {
        Route::get('/users/admins', [UserManagementController::class, 'admins'])->name('users.admins');
        Route::get('/users/staff', [UserManagementController::class, 'staff'])->name('users.staff');
        Route::get('/users/departments', [UserManagementController::class, 'departmentUsers'])->name('users.departments');
        Route::get('/users/{target}/deactivated', [UserManagementController::class, 'deactivatedAccounts'])->name('users.deactivated');
        Route::get('/users/{target}/export', [UserManagementController::class, 'export'])->name('users.export');
        Route::get('/users/{target}/activity', [ActivityLogController::class, 'accountActivity'])->name('users.activity');
        Route::get('/users/{target}/performance', [ActivityLogController::class, 'accountPerformance'])->name('users.performance');
        Route::get('/users/{user}', [UserManagementController::class, 'show'])->name('users.show');
        Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/status', [UserManagementController::class, 'toggleStatus'])->name('users.status');
        Route::post('/users/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->name('users.reset-password');
    });
    Route::middleware('permission:accounts.import')->group(function () {
        Route::get('/account-imports', [AccountImportController::class, 'create'])->name('account-imports.create');
        Route::post('/account-imports/preview', [AccountImportController::class, 'preview'])->name('account-imports.preview');
        Route::post('/account-imports/confirm', [AccountImportController::class, 'confirm'])->name('account-imports.confirm');
        Route::get('/account-imports/template', [AccountImportController::class, 'template'])->name('account-imports.template');
        Route::get('/account-imports/history', [AccountImportController::class, 'history'])->middleware('permission:imports.view')->name('account-imports.history');
        Route::get('/account-imports/history/{importBatch}', [AccountImportController::class, 'show'])->middleware('permission:imports.view')->name('account-imports.show');
        Route::get('/imports/{target}', [UserImportController::class, 'create'])->name('imports.create');
        Route::get('/imports/{target}/template', [UserImportController::class, 'template'])->name('imports.template');
        Route::post('/imports/{target}/preview', [UserImportController::class, 'preview'])->name('imports.preview');
        Route::post('/imports/{target}/validate', [UserImportController::class, 'validatePreview'])->name('imports.validate');
        Route::post('/imports/{target}/confirm', [UserImportController::class, 'confirm'])->name('imports.confirm');
    });
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar');
    Route::get('/calendar/events', [CalendarController::class, 'events'])->name('calendar.events');
    Route::get('/reports', [ReportsController::class, 'index'])->middleware('permission:reports.view')->name('reports');
    Route::get('/reports/export', [ReportsController::class, 'export'])->middleware('permission:reports.view')->name('reports.export');
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->middleware('permission:activity.view')->name('activity-logs');
    Route::get('/roles', [RoleManagementController::class, 'index'])->middleware('permission:roles.manage')->name('roles.index');
    Route::put('/roles/{role}/permissions', [RoleManagementController::class, 'update'])->middleware('permission:roles.manage')->name('roles.permissions.update');
    Route::get('/settings', [SettingsController::class, 'index'])->middleware('permission:settings.manage')->name('settings');
});

Route::middleware(['auth', 'password.change.required', 'role:super_admin,admin,staff'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/', [StaffDashboardController::class, 'index'])->middleware('permission:staff.dashboard.view')->name('dashboard');
    Route::get('/dashboard/calendar-events', [StaffDashboardController::class, 'calendarEvents'])->middleware('permission:staff.dashboard.view')->name('dashboard.calendar-events');
    Route::middleware('permission:events.review')->group(function () {
        Route::get('/event-requests', [RequestProcessingController::class, 'events'])->name('events');
        Route::get('/event-requests/{eventRequest}/documents/{documentIndex}', [EventRequestController::class, 'downloadSupportingDocument'])
            ->whereNumber('documentIndex')
            ->name('events.documents.download');
        Route::get('/event-requests/{eventRequest}/documents/{documentIndex}/preview', [EventRequestController::class, 'previewSupportingDocument'])
            ->whereNumber('documentIndex')
            ->name('events.documents.preview');
        Route::post('/event-requests/{eventRequest}/approve', [RequestProcessingController::class, 'approveEvent'])->name('events.approve');
        Route::post('/event-requests/{eventRequest}/reject', [RequestProcessingController::class, 'rejectEvent'])->name('events.reject');
        Route::get('/event-reports/data', [StaffEventRequestReportController::class, 'data'])->name('event-reports.data');
        Route::get('/event-reports/export', [StaffEventRequestReportController::class, 'export'])->name('event-reports.export');
    });
    Route::middleware('permission:equipment.manage')->group(function () {
        Route::get('/equipment-requests', [RequestProcessingController::class, 'equipment'])->name('equipment-requests');
        Route::post('/equipment-requests/{equipmentRequest}/approve', [RequestProcessingController::class, 'approveEquipment'])->name('equipment-requests.approve');
        Route::post('/equipment-requests/{equipmentRequest}/reject', [RequestProcessingController::class, 'rejectEquipment'])->name('equipment-requests.reject');
        Route::post('/equipment-requests/{equipmentRequest}/return', [RequestProcessingController::class, 'returnEquipment'])->name('equipment-requests.return');
        Route::get('/equipment', [App\Http\Controllers\Staff\EquipmentController::class, 'index'])->name('equipment');
        Route::post('/equipment', [App\Http\Controllers\Staff\EquipmentController::class, 'store'])->name('equipment.store');
        Route::put('/equipment/{equipment}', [App\Http\Controllers\Staff\EquipmentController::class, 'update'])->name('equipment.update');
        Route::patch('/equipment/{equipment}/archive', [App\Http\Controllers\Staff\EquipmentController::class, 'archive'])->name('equipment.archive');
    });
});

Route::middleware(['auth', 'password.change.required', 'role:department_user'])->prefix('department')->name('department.')->group(function () {
    Route::get('/', [DepartmentDashboardController::class, 'index'])->middleware('permission:department.dashboard.view')->name('dashboard');
    Route::get('/approved-events', [DepartmentDashboardController::class, 'approvedEvents'])->middleware('permission:department.dashboard.view')->name('approved-events');
    Route::put('/event-requests/{eventRequest}', [EventRequestController::class, 'update'])
        ->middleware('permission:requests.submit')
        ->name('event-requests.update');
    Route::post('/event-requests/{eventRequest}/remind', [EventRequestController::class, 'remindStaff'])
        ->middleware('permission:requests.submit')
        ->name('event-requests.remind');
    Route::get('/activity-history', [DepartmentDashboardController::class, 'activityHistory'])->middleware('permission:requests.view_own')->name('activity-history');
});

Route::middleware('auth')->group(function () {
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->name('notifications.read');
    Route::get('/change-password', [PasswordChangeController::class, 'create'])->name('password.change');
    Route::put('/change-password', [PasswordChangeController::class, 'update'])->name('password.change.update');
});

require __DIR__.'/Login.php';
