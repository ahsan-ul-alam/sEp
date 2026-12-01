<?php

use App\Http\Controllers\Admin\ApplicationController as AdminApplicationController;
use App\Http\Controllers\Admin\ApplicationTypeController;
use App\Http\Controllers\Admin\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BulkActionController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DesignationController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeDocumentController;
use App\Http\Controllers\Admin\EmployeeSalaryController;
use App\Http\Controllers\Admin\HolidayController;
use App\Http\Controllers\Admin\LeaveController as AdminLeaveController;
use App\Http\Controllers\Admin\LeaveTypeController;
use App\Http\Controllers\Admin\NoticeController;
use App\Http\Controllers\Admin\OfficeController;
use App\Http\Controllers\Admin\OfficeNetworkController;
use App\Http\Controllers\Admin\PayrollController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SalaryAdvanceController;
use App\Http\Controllers\Admin\SalaryComponentController;
use App\Http\Controllers\Admin\SalaryPaymentController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\ShiftController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NoticeFeedController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Self\ApplicationController as MyApplicationController;
use App\Http\Controllers\Self\AttendanceController as MyAttendanceController;
use App\Http\Controllers\Self\LeaveController as MyLeaveController;
use App\Http\Controllers\Self\PayslipController as MyPayslipController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

/*
| Authentication (no public registration).
*/
Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:password-reset')->name('password.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('password/change', [PasswordChangeController::class, 'edit'])->name('password.change');
    Route::put('password/change', [PasswordChangeController::class, 'update'])->name('password.change.update');

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/count', [NotificationController::class, 'count'])->name('notifications.count');
    Route::get('notifications/recent', [NotificationController::class, 'recent'])->name('notifications.recent');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/bulk', [NotificationController::class, 'bulk'])->name('notifications.bulk');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::get('notices', [NoticeFeedController::class, 'index'])->name('notices.feed');
    Route::get('notices/{notice}', [NoticeFeedController::class, 'show'])->name('notices.feed.show');
    Route::get('notices/{notice}/attachment', [NoticeFeedController::class, 'attachment'])->name('notices.feed.attachment');

    Route::get('employees/{employee}/photo', [EmployeeController::class, 'photo'])->name('employees.photo');
    // Authorized by EmployeePolicy::viewDocuments (owner or permitted, department-scoped staff).
    Route::get('employees/{employee}/documents/{document}', [EmployeeDocumentController::class, 'download'])->name('employees.documents.download');

    /*
    | Employee self-service. Available outside the office network; only attendance actions are network-restricted.
    */
    Route::prefix('my')->name('my.')->group(function (): void {
        Route::get('attendance', [MyAttendanceController::class, 'index'])->name('attendance.index');
        Route::get('attendance/status', [MyAttendanceController::class, 'status'])->middleware('throttle:ajax')->name('attendance.status');
        Route::post('attendance/sign-in', [MyAttendanceController::class, 'signIn'])->middleware('throttle:attendance')->name('attendance.sign-in');
        Route::post('attendance/sign-out', [MyAttendanceController::class, 'signOut'])->middleware('throttle:attendance')->name('attendance.sign-out');
        Route::post('attendance/corrections', [MyAttendanceController::class, 'requestCorrection'])->name('attendance.corrections.store');

        Route::get('leave', [MyLeaveController::class, 'index'])->name('leave.index');
        Route::post('leave', [MyLeaveController::class, 'store'])->name('leave.store');
        Route::post('leave/preview', [MyLeaveController::class, 'preview'])->name('leave.preview');
        Route::post('leave/{leaveRequest}/cancellation', [MyLeaveController::class, 'requestCancellation'])->name('leave.cancellation');
        Route::get('leave/{leaveRequest}/attachment', [MyLeaveController::class, 'attachment'])->name('leave.attachment');

        Route::get('applications', [MyApplicationController::class, 'index'])->name('applications.index');
        Route::get('applications/create', [MyApplicationController::class, 'create'])->name('applications.create');
        Route::post('applications', [MyApplicationController::class, 'store'])->name('applications.store');
        Route::get('applications/{application}', [MyApplicationController::class, 'show'])->name('applications.show');
        Route::post('applications/{application}/resubmit', [MyApplicationController::class, 'resubmit'])->name('applications.resubmit');
        Route::post('applications/{application}/cancel', [MyApplicationController::class, 'cancel'])->name('applications.cancel');
        Route::post('applications/{application}/comments', [MyApplicationController::class, 'comment'])->name('applications.comment');
        Route::get('applications/{application}/attachments/{attachment}', [MyApplicationController::class, 'attachment'])->name('applications.attachment');

        Route::get('payslips', [MyPayslipController::class, 'index'])->name('payslips.index');
        Route::get('payslips/{payroll}', [MyPayslipController::class, 'show'])->name('payslips.show');
        Route::get('payslips/{payroll}/pdf', [MyPayslipController::class, 'pdf'])->name('payslips.pdf');
    });

    /*
    | Management.
    */
    Route::prefix('admin')->group(function (): void {
        Route::get('/', [AdminDashboardController::class, 'index'])->middleware('can:dashboard.admin')->name('admin.dashboard');

        // Bulk actions for every list; per-resource/per-action permissions are enforced in the controller.
        Route::post('bulk/{resource}', BulkActionController::class)->middleware('throttle:ajax')->name('bulk.handle');

        Route::middleware('can:employees.view')->group(function (): void {
            Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
            Route::get('employees/create', [EmployeeController::class, 'create'])->middleware('can:employees.create')->name('employees.create');
            Route::post('employees', [EmployeeController::class, 'store'])->middleware('can:employees.create')->name('employees.store');
            Route::get('employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
            Route::get('employees/{employee}/edit', [EmployeeController::class, 'edit'])->middleware('can:employees.update')->name('employees.edit');
            Route::put('employees/{employee}', [EmployeeController::class, 'update'])->middleware('can:employees.update')->name('employees.update');
            Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])->middleware('can:employees.delete')->name('employees.destroy');
            Route::get('employees/{employee}/id-card', [EmployeeController::class, 'idCard'])->name('employees.id-card');
            Route::post('employees/{employee}/change', [EmployeeController::class, 'recordChange'])->middleware('can:employees.update')->name('employees.change');
            Route::post('employees/{employee}/account', [EmployeeController::class, 'account'])->middleware('can:users.manage')->name('employees.account');
            Route::post('employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])->middleware('can:employees.documents')->name('employees.documents.store');
            Route::delete('employees/{employee}/documents/{document}', [EmployeeDocumentController::class, 'destroy'])->middleware('can:employees.documents')->name('employees.documents.destroy');
            Route::post('employees/{employee}/salary', [EmployeeSalaryController::class, 'store'])->middleware('can:salary.manage')->name('employees.salary.store');
            Route::post('employees/{employee}/shift', [ShiftController::class, 'assignEmployee'])->middleware('can:shifts.manage')->name('employees.shift.store');
        });

        Route::resource('departments', DepartmentController::class)->except(['show', 'create', 'edit'])->middleware('can:departments.manage');
        Route::resource('designations', DesignationController::class)->except(['show', 'create', 'edit'])->middleware('can:designations.manage');

        Route::get('offices', [OfficeController::class, 'index'])->name('offices.index');
        Route::post('offices', [OfficeController::class, 'store'])->middleware('can:offices.manage')->name('offices.store');
        Route::get('offices/{office}', [OfficeController::class, 'show'])->name('offices.show');
        Route::put('offices/{office}', [OfficeController::class, 'update'])->middleware('can:offices.manage')->name('offices.update');
        Route::middleware('can:office_networks.manage')->group(function (): void {
            Route::get('offices/{office}/current-ip', [OfficeNetworkController::class, 'currentIp'])->name('offices.networks.current-ip');
            Route::post('offices/{office}/networks', [OfficeNetworkController::class, 'store'])->name('offices.networks.store');
            Route::put('offices/{office}/networks/{network}', [OfficeNetworkController::class, 'update'])->name('offices.networks.update');
            Route::delete('offices/{office}/networks/{network}', [OfficeNetworkController::class, 'destroy'])->name('offices.networks.destroy');
        });

        Route::middleware('can:shifts.manage')->group(function (): void {
            Route::resource('shifts', ShiftController::class)->except(['show', 'create', 'edit', 'destroy']);
            Route::post('shifts/assignments', [ShiftController::class, 'assign'])->name('shifts.assign');
            Route::delete('shifts/assignments/{assignment}', [ShiftController::class, 'endAssignment'])->name('shifts.assignments.end');
        });

        Route::resource('holidays', HolidayController::class)->except(['show', 'create', 'edit'])->middleware('can:holidays.manage');

        Route::middleware('can:attendance.view')->group(function (): void {
            Route::get('attendance', [AdminAttendanceController::class, 'index'])->name('attendance.index');
            Route::get('attendance/attempts', [AdminAttendanceController::class, 'attempts'])->name('attendance.attempts');
            Route::get('attendance/exceptions', [AdminAttendanceController::class, 'exceptions'])->name('attendance.exceptions');
            Route::post('attendance/exceptions', [AdminAttendanceController::class, 'storeException'])->middleware('can:attendance.approve')->name('attendance.exceptions.store');
            Route::post('attendance/exceptions/{exception}/revoke', [AdminAttendanceController::class, 'revokeException'])->middleware('can:attendance.approve')->name('attendance.exceptions.revoke');
            Route::get('attendance/employees/{employee}', [AdminAttendanceController::class, 'employee'])->name('attendance.employee');
            Route::post('attendance/employees/{employee}/adjust', [AdminAttendanceController::class, 'adjust'])->middleware('can:attendance.correct')->name('attendance.adjust');
        });

        Route::get('applications', [AdminApplicationController::class, 'index'])->name('applications.index');
        Route::get('applications/{application}', [AdminApplicationController::class, 'show'])->name('applications.show');
        Route::post('applications/{application}/approve', [AdminApplicationController::class, 'approve'])->name('applications.approve');
        Route::post('applications/{application}/reject', [AdminApplicationController::class, 'reject'])->name('applications.reject');
        Route::post('applications/{application}/return', [AdminApplicationController::class, 'returnForRevision'])->name('applications.return');
        Route::post('applications/{application}/review', [AdminApplicationController::class, 'review'])->middleware('can:applications.review')->name('applications.review');
        Route::post('applications/{application}/comments', [AdminApplicationController::class, 'comment'])->middleware('can:applications.review')->name('applications.comment');
        Route::post('applications/{application}/complete', [AdminApplicationController::class, 'complete'])->name('applications.complete');
        Route::get('applications/{application}/attachments/{attachment}', [AdminApplicationController::class, 'attachment'])->name('applications.attachment');

        Route::middleware('can:applications.manage_types')->group(function (): void {
            Route::resource('application-types', ApplicationTypeController::class)->except(['show', 'destroy']);
        });

        Route::get('leave/requests', [AdminLeaveController::class, 'requests'])->name('leave.requests.index');
        Route::get('leave/calendar', [AdminLeaveController::class, 'calendar'])->name('leave.calendar');
        Route::post('leave/requests/{leaveRequest}/cancel', [AdminLeaveController::class, 'cancel'])->name('leave.requests.cancel');
        Route::get('leave/requests/{leaveRequest}/attachment', [AdminLeaveController::class, 'attachment'])->name('leave.requests.attachment');
        Route::middleware('can:leave.manage')->group(function (): void {
            Route::get('leave/balances', [AdminLeaveController::class, 'balances'])->name('leave.balances.index');
            Route::post('leave/balances/{balance}/adjust', [AdminLeaveController::class, 'adjust'])->name('leave.balances.adjust');
            Route::post('leave/balances/allocate', [AdminLeaveController::class, 'allocate'])->name('leave.balances.allocate');
            Route::resource('leave-types', LeaveTypeController::class)->except(['show', 'create', 'edit', 'destroy']);
        });

        Route::middleware('can:salary.manage')->group(function (): void {
            Route::resource('salary-components', SalaryComponentController::class)->except(['show', 'create', 'edit', 'destroy']);
            Route::get('salary-advances', [SalaryAdvanceController::class, 'index'])->name('salary-advances.index');
            Route::post('salary-advances', [SalaryAdvanceController::class, 'store'])->name('salary-advances.store');
            Route::post('salary-advances/{advance}/disburse', [SalaryAdvanceController::class, 'disburse'])->name('salary-advances.disburse');
            Route::post('salary-advances/{advance}/cancel', [SalaryAdvanceController::class, 'cancel'])->name('salary-advances.cancel');
        });

        Route::middleware('can:payroll.view')->group(function (): void {
            Route::get('payroll', [PayrollController::class, 'index'])->name('payroll.index');
            Route::post('payroll', [PayrollController::class, 'store'])->middleware('can:payroll.prepare')->name('payroll.store');
            Route::get('payroll/{period}', [PayrollController::class, 'show'])->name('payroll.show');
            Route::get('payroll/{period}/export', [PayrollController::class, 'export'])->name('payroll.export');
            Route::post('payroll/{period}/generate', [PayrollController::class, 'generate'])->middleware('can:payroll.prepare')->name('payroll.generate');
            Route::post('payroll/{period}/submit', [PayrollController::class, 'submit'])->middleware('can:payroll.prepare')->name('payroll.submit');
            Route::post('payroll/{period}/approve', [PayrollController::class, 'approve'])->middleware('can:payroll.approve')->name('payroll.approve');
            Route::post('payroll/{period}/reopen', [PayrollController::class, 'reopen'])->middleware('can:payroll.approve')->name('payroll.reopen');
            Route::post('payroll/{period}/publish', [PayrollController::class, 'publish'])->middleware('can:payroll.publish')->name('payroll.publish');
            Route::post('payroll/{period}/close', [PayrollController::class, 'close'])->middleware('can:payroll.approve')->name('payroll.close');
            Route::get('payroll/{period}/payrolls/{payroll}', [PayrollController::class, 'payroll'])->name('payroll.payroll');
            Route::get('payroll/{period}/payrolls/{payroll}/pdf', [PayrollController::class, 'payslip'])->name('payroll.payslip');
            Route::post('payroll/{period}/payrolls/{payroll}/recalculate', [PayrollController::class, 'recalculate'])->middleware('can:payroll.prepare')->name('payroll.recalculate');
            Route::post('payroll/{period}/payrolls/{payroll}/adjustments', [PayrollController::class, 'addAdjustment'])->middleware('can:payroll.prepare')->name('payroll.adjustments.store');
            Route::delete('payroll/{period}/payrolls/{payroll}/adjustments/{item}', [PayrollController::class, 'removeAdjustment'])->middleware('can:payroll.prepare')->name('payroll.adjustments.destroy');
            Route::post('payroll/{period}/payrolls/{payroll}/payments', [SalaryPaymentController::class, 'store'])->middleware('can:payroll.pay')->name('payroll.payments.store');
            Route::get('payroll/payments/{payment}/document', [SalaryPaymentController::class, 'document'])->name('payroll.payments.document');
        });

        Route::middleware('can:notices.manage')->group(function (): void {
            Route::resource('manage/notices', NoticeController::class)->except(['show'])->names('notices')->parameters(['notices' => 'notice']);
        });

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/{report}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('reports/{report}/export/{format}', [ReportController::class, 'export'])->whereIn('format', ['csv', 'pdf'])->name('reports.export');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit.view')->name('audit.index');

        Route::get('settings', [SettingsController::class, 'edit'])->middleware('can:settings.manage')->name('settings.edit');
        Route::post('settings', [SettingsController::class, 'update'])->middleware('can:settings.manage')->name('settings.update');

        Route::middleware('can:roles.manage')->group(function (): void {
            Route::resource('roles', RoleController::class)->except(['show']);
        });

        Route::middleware('can:users.manage')->group(function (): void {
            Route::get('users', [UserController::class, 'index'])->name('users.index');
            Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::post('users/{user}/status', [UserController::class, 'status'])->name('users.status');
            Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        });
    });
});
