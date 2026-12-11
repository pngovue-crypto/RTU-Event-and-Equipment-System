<?php

use App\Http\Controllers\Admin\AccountImportController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EquipmentController as AdminEquipmentController;
use App\Http\Controllers\Admin\EquipmentReportController;
use App\Http\Controllers\Admin\EventRequestReportController as AdminEventRequestReportController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\RoleManagementController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserImportController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\Department\DashboardController as DepartmentDashboardController;
use App\Http\Controllers\Department\EquipmentController as DepartmentEquipmentController;
use App\Http\Controllers\EquipmentRequestController;
use App\Http\Controllers\EventRequestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileSettingsController;
use App\Http\Controllers\Public\EquipmentController;
use App\Http\Controllers\Public\EventController;
use App\Http\Controllers\Staff\DashboardController as StaffDashboardController;
use App\Http\Controllers\Staff\EquipmentController as StaffEquipmentController;
use App\Http\Controllers\Staff\EquipmentRequestReportController;
use App\Http\Controllers\Staff\EventRequestReportController as StaffEventRequestReportController;
use App\Http\Controllers\Staff\RequestProcessingController;
use App\Models\Equipment;
use App\Models\Event;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $upcomingEvents = Event::publicApproved()
        ->where('ends_at', '>=', now())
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
    Route::get('/approved-events/history', [CalendarController::class, 'eventHistory'])->middleware('permission:admin.dashboard.view')->name('approved-events.history');
    Route::get('/event-request-reports', [AdminEventRequestReportController::class, 'index'])->middleware('permission:reports.view')->name('event-request-reports');
    Route::get('/event-request-reports/data', [AdminEventRequestReportController::class, 'data'])->middleware('permission:reports.view')->name('event-request-reports.data');
    Route::get('/event-request-reports/export', [AdminEventRequestReportController::class, 'export'])->middleware('permission:reports.view')->name('event-request-reports.export');
    Route::get('/equipment', [StaffEquipmentController::class, 'index'])->middleware('permission:equipment.manage')->name('equipment');
    Route::middleware('permission:equipment.manage')->group(function () {
        Route::post('/equipment', [AdminEquipmentController::class, 'store'])->name('equipment.store');
        Route::post('/equipment/categories', [AdminEquipmentController::class, 'storeCategory'])->name('equipment.categories.store');
        Route::delete('/equipment/categories/{category}', [AdminEquipmentController::class, 'destroyCategory'])->name('equipment.categories.destroy');
        Route::patch('/equipment/{equipment}/void', [AdminEquipmentController::class, 'void'])->name('equipment.void');
        Route::patch('/equipment/{equipment}/restore', [AdminEquipmentController::class, 'restore'])->name('equipment.restore');
        Route::put('/equipment/{equipment}', [AdminEquipmentController::class, 'update'])->name('equipment.update');
        Route::patch('/equipment-condition-reports/{conditionReport}/review', [AdminEquipmentController::class, 'reviewConditionReport'])->name('equipment-condition-reports.review');
        Route::get('/equipment-reports/data', [EquipmentReportController::class, 'data'])->middleware('permission:reports.view')->name('equipment-reports.data');
        Route::get('/equipment-reports/export', [EquipmentReportController::class, 'export'])->middleware('permission:reports.view')->name('equipment-reports.export');
    });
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
    Route::get('/activity-logs/modal', [ActivityLogController::class, 'modalIndex'])->middleware('permission:activity.view')->name('activity-logs.modal');
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->middleware('permission:activity.view')->name('activity-logs');
    Route::get('/roles', [RoleManagementController::class, 'index'])->middleware('permission:roles.manage')->name('roles.index');
    Route::put('/roles/{role}/permissions', [RoleManagementController::class, 'update'])->middleware('permission:roles.manage')->name('roles.permissions.update');
    Route::middleware('permission:settings.manage')->group(function () {
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/backups', [SettingsController::class, 'createBackup'])->name('settings.backups.create');
        Route::get('/settings/backups/{systemBackup}/download', [SettingsController::class, 'downloadBackup'])->name('settings.backups.download');
        Route::post('/settings/backups/{systemBackup}/restore', [SettingsController::class, 'restoreBackup'])->name('settings.backups.restore');
    });
});

Route::middleware(['auth', 'password.change.required', 'role:super_admin,admin,staff'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/', [StaffDashboardController::class, 'index'])->middleware('permission:staff.dashboard.view')->name('dashboard');
    Route::view('/reports', 'staff.reports')->name('reports');
    Route::get('/dashboard/calendar-events', [StaffDashboardController::class, 'calendarEvents'])->middleware('permission:staff.dashboard.view')->name('dashboard.calendar-events');
    Route::middleware('permission:events.review')->group(function () {
        Route::get('/event-requests', [RequestProcessingController::class, 'events'])->name('events');
        Route::get('/events/history', [RequestProcessingController::class, 'eventHistory'])->name('events.history');
        Route::post('/events/{event}/notify-department-users', [RequestProcessingController::class, 'notifyDepartmentUsers'])->name('events.notify-department-users');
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
        Route::get('/equipment-requests/report-data', [EquipmentRequestReportController::class, 'data'])->name('equipment-requests.report-data');
        Route::get('/equipment-requests/report-export', [EquipmentRequestReportController::class, 'export'])->name('equipment-requests.report-export');
        Route::post('/equipment-requests/{equipmentRequest}/approve', [RequestProcessingController::class, 'approveEquipment'])->name('equipment-requests.approve');
        Route::post('/equipment-requests/{equipmentRequest}/reject', [RequestProcessingController::class, 'rejectEquipment'])->name('equipment-requests.reject');
        Route::post('/equipment-requests/{equipmentRequest}/handover', [RequestProcessingController::class, 'confirmEquipmentHandover'])->name('equipment-requests.handover');
        Route::post('/equipment-requests/{equipmentRequest}/no-show', [RequestProcessingController::class, 'markEquipmentNoShow'])->name('equipment-requests.no-show');
        Route::post('/equipment-requests/{equipmentRequest}/notify-missed', [RequestProcessingController::class, 'notifyMissedEquipmentPickup'])->name('equipment-requests.notify-missed');
        Route::post('/equipment-requests/{equipmentRequest}/schedule-note', [RequestProcessingController::class, 'noteEquipmentScheduleAdjustment'])->name('equipment-requests.schedule-note');
        Route::post('/equipment-requests/{equipmentRequest}/return', [RequestProcessingController::class, 'returnEquipment'])->name('equipment-requests.return');
        Route::post('/equipment-returns/{equipmentRequest}/report', [RequestProcessingController::class, 'reportEquipmentReturn'])->name('equipment-returns.report');
        Route::post('/equipment-returns/{equipmentRequest}/fee-paid', [RequestProcessingController::class, 'markEquipmentReturnFeePaid'])->name('equipment-returns.fee-paid');
        Route::post('/equipment-requests/{equipmentRequest}/extend', [RequestProcessingController::class, 'extendEquipment'])->name('equipment-requests.extend');
        Route::post('/equipment-requests/{equipmentRequest}/violation', [RequestProcessingController::class, 'markEquipmentViolation'])->name('equipment-requests.violation');
        Route::post('/equipment-issues/{issueReport}/review', [RequestProcessingController::class, 'reviewEquipmentIssue'])->name('equipment-issues.review');
        Route::get('/equipment/schedule', [StaffEquipmentController::class, 'schedule'])->name('equipment-schedule');
        Route::get('/equipment', [StaffEquipmentController::class, 'index'])->name('equipment');
        Route::put('/equipment/{equipment}', [StaffEquipmentController::class, 'update'])->name('equipment.update');
        Route::post('/equipment/{equipment}/condition-reports', [StaffEquipmentController::class, 'reportCondition'])->name('equipment-condition-reports.store');
        Route::get('/equipment-reports/data', [EquipmentReportController::class, 'data'])->name('equipment-reports.data');
        Route::get('/equipment-reports/export', [EquipmentReportController::class, 'export'])->name('equipment-reports.export');
        Route::get('/equipment-return-requests', [StaffEquipmentController::class, 'returnRequests'])->name('equipment-return-requests');
    });
    Route::middleware('role:super_admin,admin')->group(function () {
        Route::post('/equipment', [AdminEquipmentController::class, 'store'])->name('equipment.store');
        Route::patch('/equipment/{equipment}/archive', [AdminEquipmentController::class, 'void'])->name('equipment.archive');
    });
});

Route::middleware(['auth', 'password.change.required', 'role:department_user'])->prefix('department')->name('department.')->group(function () {
    Route::get('/', [DepartmentDashboardController::class, 'index'])->middleware('permission:department.dashboard.view')->name('dashboard');
    Route::get('/approved-events', [DepartmentDashboardController::class, 'approvedEvents'])->middleware('permission:department.dashboard.view')->name('approved-events');
    Route::put('/event-requests/{eventRequest}', [EventRequestController::class, 'update'])
        ->middleware('permission:requests.submit')
        ->name('event-requests.update');
    Route::post('/event-requests/{eventRequest}/cancel', [EventRequestController::class, 'cancel'])
        ->middleware('permission:requests.submit')
        ->name('event-requests.cancel');
    Route::post('/event-requests/{eventRequest}/remind', [EventRequestController::class, 'remindStaff'])
        ->middleware('permission:requests.submit')
        ->name('event-requests.remind');
    Route::get('/activity-history', [DepartmentDashboardController::class, 'activityHistory'])->middleware('permission:requests.view_own')->name('activity-history');
    Route::middleware('permission:requests.submit')->group(function () {
        Route::get('/equipment', [DepartmentEquipmentController::class, 'index'])->name('equipment');
        Route::post('/equipment/{equipment}/favorite', [DepartmentEquipmentController::class, 'toggleFavorite'])->name('equipment.favorites.toggle');
        Route::post('/equipment/{equipment}/requests', [DepartmentEquipmentController::class, 'store'])->name('equipment.requests.store');
        Route::post('/equipment-requests/{equipmentRequest}/return', [DepartmentEquipmentController::class, 'requestReturn'])->name('equipment.requests.return');
        Route::post('/equipment-requests/{equipmentRequest}/report', [DepartmentEquipmentController::class, 'reportIssue'])->name('equipment.requests.report');
    });
});

Route::middleware(['auth', 'password.change.required'])->group(function () {
    Route::get('/profile-settings', [ProfileSettingsController::class, 'show'])->name('profile.settings');
    Route::put('/profile-settings', [ProfileSettingsController::class, 'update'])->name('profile.update');
    Route::put('/profile-settings/preferences', [ProfileSettingsController::class, 'updatePreferences'])->name('profile.preferences.update');
    Route::post('/profile-settings/photo', [ProfileSettingsController::class, 'storePhoto'])->name('profile.photo.store');
    Route::delete('/profile-settings/photo', [ProfileSettingsController::class, 'destroyPhoto'])->name('profile.photo.destroy');
    Route::get('/my-activity-logs', [ProfileSettingsController::class, 'activityLogs'])->name('profile.activity-logs');
    Route::post('/profile-settings/logout-all-devices', [ProfileSettingsController::class, 'logoutAllDevices'])
        ->name('profile.sessions.destroy');
});

Route::middleware('auth')->group(function () {
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->name('notifications.read');
    Route::get('/change-password', [PasswordChangeController::class, 'create'])->name('password.change');
    Route::put('/change-password', [PasswordChangeController::class, 'update'])->name('password.change.update');
});

require __DIR__.'/Login.php';
