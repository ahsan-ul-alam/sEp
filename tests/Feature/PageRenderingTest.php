<?php

use App\Models\Application;
use App\Models\ApplicationType;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Reports\ReportCatalog;
use Database\Seeders\DemoSeeder;

/**
 * Renders every screen with realistic demo data so Blade/runtime errors surface in CI.
 */
beforeEach(function () {
    travelToLocal('2026-12-07 10:00:00');
    $this->seed(DemoSeeder::class);
    $this->admin = User::query()->where('email', 'admin@demo.test')->sole();
});

test('every management page renders for a super admin', function () {
    $employee = Employee::query()->where('email', 'employee@demo.test')->sole();
    $period = PayrollPeriod::query()->firstOrFail();
    $payroll = Payroll::query()->firstOrFail();
    $application = Application::query()->firstOrFail();

    $urls = [
        route('admin.dashboard'), route('employees.index'), route('employees.create'), route('employees.show', $employee),
        route('employees.edit', $employee), route('employees.id-card', $employee), route('departments.index'), route('designations.index'),
        route('offices.index'), route('offices.show', Office::query()->firstOrFail()), route('shifts.index'), route('holidays.index'),
        route('attendance.index'), route('attendance.employee', $employee), route('attendance.attempts'), route('attendance.exceptions'),
        route('applications.index'), route('applications.index', ['view' => 'all']), route('applications.show', $application),
        route('application-types.index'), route('application-types.create'), route('application-types.edit', $application->type),
        route('leave.requests.index'), route('leave.calendar'), route('leave.balances.index'), route('leave-types.index'),
        route('salary-components.index'), route('salary-advances.index'), route('payroll.index'), route('payroll.show', $period),
        route('payroll.payroll', [$period, $payroll]), route('notices.index'), route('notices.create'), route('reports.index'),
        route('audit.index'), route('settings.edit'), route('roles.index'), route('roles.create'), route('users.index'),
        route('users.edit', $employee->user), route('profile.edit'), route('notifications.index'), route('notices.feed'), route('password.change'),
    ];

    foreach ($urls as $url) {
        $response = $this->actingAs($this->admin)->get($url);
        expect($response->status())->toBe(200, "{$url} => ".($response->exception?->getMessage() ?? ''));
    }

    foreach ([route('employees.index', ['search' => 'Rafiq']), route('attendance.index'), route('applications.index'), route('leave.requests.index'),
        route('leave.balances.index'), route('payroll.show', $period), route('audit.index')] as $url) {
        $response = $this->actingAs($this->admin)->get($url, ['X-Partial' => '1']);
        expect($response->status())->toBe(200, $url)
            ->and($response->getContent())->not->toContain('<html');
    }
});

test('every report renders and exports for a super admin', function () {
    $employee = Employee::query()->where('email', 'employee@demo.test')->sole();

    foreach (array_keys(app(ReportCatalog::class)->all()) as $key) {
        $this->actingAs($this->admin)->get(route('reports.show', [$key, 'employee' => $employee->id, 'month' => '2026-11']))->assertOk();
        $this->actingAs($this->admin)->get(route('reports.export', [$key, 'csv', 'employee' => $employee->id]))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    $this->actingAs($this->admin)->get(route('reports.export', ['monthly-attendance', 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($this->admin)->get(route('payroll.payslip', [PayrollPeriod::query()->firstOrFail(), Payroll::query()->firstOrFail()]))->assertOk();
});

test('every self-service page renders for an employee, including partial AJAX fragments', function () {
    $user = User::query()->where('email', 'employee@demo.test')->sole();
    $application = $user->employee->applications()->firstOrFail();

    foreach ([
        route('dashboard'), route('my.attendance.index'), route('my.leave.index'), route('my.applications.index'),
        route('my.applications.create'), route('my.applications.create', ['type' => ApplicationType::query()->where('code', 'general')->value('id')]),
        route('my.applications.show', $application), route('my.payslips.index'), route('notices.feed'), route('notifications.index'), route('profile.edit'),
    ] as $url) {
        $this->actingAs($user)->get($url)->assertOk();
    }

    $partial = $this->actingAs($user)->get(route('my.applications.index'), ['X-Partial' => '1']);
    expect($partial->status())->toBe(200, (string) $partial->exception?->getMessage());
    $partial->assertDontSee('<html', false)->assertSee($application->tracking_number);
    $this->actingAs($user)->getJson(route('my.attendance.status'))->assertOk()->assertJsonStructure(['state' => ['network', 'can_sign_in', 'can_sign_out']]);
    $this->actingAs($user)->getJson(route('notifications.recent'))->assertOk()->assertJsonStructure(['unread', 'notifications']);
});

test('the department manager overview renders scoped to their department', function () {
    $manager = User::query()->where('email', 'manager@demo.test')->sole();

    $this->actingAs($manager)->get(route('admin.dashboard'))->assertOk();
    $this->actingAs($manager)->get(route('employees.index'))->assertOk()
        ->assertSee('Rafiq Ahmed')->assertDontSee('Tanvir Hasan');
    $this->actingAs($manager)->get(route('attendance.index'))->assertOk()->assertDontSee('Imran Chowdhury');
});
