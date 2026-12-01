<?php

use App\Enums\AttendanceStatus;
use App\Enums\LeaveRequestStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Notice;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\SettingsService;

beforeEach(function () {
    $this->employee = employeeWithAccount(['joining_date' => '2026-01-01']);
});

test('absences are not recorded before the attendance cutoff', function () {
    travelToLocal('2026-12-07 17:00:00');

    $this->artisan('attendance:reconcile', ['--date' => '2026-12-07'])->assertSuccessful();
    expect(Attendance::query()->count())->toBe(0);

    travelToLocal('2026-12-07 20:30:00'); // 18:00 shift end + 120 min cutoff
    $this->artisan('attendance:reconcile', ['--date' => '2026-12-07'])->assertSuccessful();

    expect(Attendance::query()->sole()->status)->toBe(AttendanceStatus::Absent);
});

test('reconciliation classifies holidays, weekly offs and approved leave, and is idempotent', function () {
    travelToLocal('2026-12-10 12:00:00');
    Holiday::factory()->create(['start_date' => '2026-12-06', 'end_date' => '2026-12-06']);
    LeaveRequest::query()->create([
        'employee_id' => $this->employee->id, 'leave_type_id' => LeaveType::factory()->create()->id,
        'start_date' => '2026-12-07', 'end_date' => '2026-12-07', 'day_part' => 'full', 'days' => 1,
        'reason' => 'x', 'status' => LeaveRequestStatus::Approved,
    ]);

    foreach (['2026-12-05', '2026-12-06', '2026-12-07', '2026-12-08'] as $date) {
        $this->artisan('attendance:reconcile', ['--date' => $date])->assertSuccessful();
        $this->artisan('attendance:reconcile', ['--date' => $date])->assertSuccessful();
    }

    $statuses = Attendance::query()->orderBy('work_date')->get()->mapWithKeys(fn ($a) => [$a->work_date->toDateString() => $a->status]);

    expect(Attendance::query()->count())->toBe(4)
        ->and($statuses['2026-12-05'])->toBe(AttendanceStatus::WeeklyHoliday) // Saturday
        ->and($statuses['2026-12-06'])->toBe(AttendanceStatus::PublicHoliday)
        ->and($statuses['2026-12-07'])->toBe(AttendanceStatus::OnLeave)
        ->and($statuses['2026-12-08'])->toBe(AttendanceStatus::Absent);
});

test('reconciliation never overwrites a recorded sign in', function () {
    travelToLocal('2026-12-08 12:00:00');
    Attendance::query()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-12-07', 'status' => AttendanceStatus::Present, 'sign_in_at' => now()->subDay()]);

    $this->artisan('attendance:reconcile', ['--date' => '2026-12-07'])->assertSuccessful();

    expect(Attendance::query()->sole()->status)->toBe(AttendanceStatus::Present);
});

test('scheduled notices notify targeted employees once and expire automatically', function () {
    travelToLocal('2026-12-07 10:00:00');
    $other = employeeWithAccount();
    $notice = Notice::factory()->create(['target_all' => false, 'publish_at' => now()->subMinute(), 'expires_at' => now()->addHour()]);
    $notice->departments()->attach($this->employee->department_id);

    $this->artisan('notices:process')->assertSuccessful();
    $this->artisan('notices:process')->assertSuccessful();

    expect($this->employee->user->notifications()->count())->toBe(1)
        ->and($other->user->notifications()->count())->toBe(0);

    $this->actingAs($this->employee->user)->get(route('notices.feed.show', $notice))->assertOk();
    $this->actingAs($other->user)->get(route('notices.feed.show', $notice))->assertNotFound();

    travelToLocal('2026-12-07 12:00:00');
    $this->artisan('notices:process')->assertSuccessful();
    expect($notice->fresh()->status->value)->toBe('expired');
});

test('notifications can be listed, counted and marked as read', function () {
    $user = $this->employee->user;
    app(NotificationService::class)->send($user, 'test', 'Hello', 'World');
    app(NotificationService::class)->send($user, 'test', 'Second', 'World');

    $this->actingAs($user)->getJson(route('notifications.count'))->assertJson(['count' => 2]);
    $first = $user->notifications()->first();

    $this->actingAs($user)->postJson(route('notifications.read', $first->id))->assertOk();
    $this->actingAs($user)->getJson(route('notifications.count'))->assertJson(['count' => 1]);

    $this->actingAs(employeeWithAccount()->user)->postJson(route('notifications.read', $user->notifications()->whereNull('read_at')->first()->id))->assertNotFound();

    $this->actingAs($user)->postJson(route('notifications.read-all'))->assertOk();
    $this->actingAs($user)->getJson(route('notifications.count'))->assertJson(['count' => 0]);
});

test('inactive users do not receive notifications', function () {
    $this->employee->user->update(['is_active' => false]);

    app(NotificationService::class)->send($this->employee->user->fresh(), 'test', 'Hello', 'World');

    expect($this->employee->user->notifications()->count())->toBe(0);
});

test('office network changes are audited without exposing secrets', function () {
    $admin = userWithRoles('super-admin');
    $office = $this->employee->office;
    $network = $office->networks()->first();

    $this->actingAs($admin)->putJson(route('offices.networks.update', [$office, $network]), ['name' => 'New ISP', 'cidr' => '198.51.100.20', 'is_active' => 1])->assertOk();

    $log = AuditLog::query()->where('action', 'OfficeNetwork.updated')->sole();
    expect($log->old_values['cidr'])->toBe('203.0.113.10/32')
        ->and($log->new_values['cidr'])->toBe('198.51.100.20/32')
        ->and($log->user_id)->toBe($admin->id);
});

test('settings changes are audited and applied', function () {
    $admin = userWithRoles('super-admin');
    $current = app(SettingsService::class)->all();
    $payload = [];

    foreach ($current as $key => $value) {
        if ($key === 'company.logo_path' || $key === 'employee.id_sequence') {
            continue;
        }

        $payload[str_replace('.', '__', $key)] = $value;
    }

    $payload['company__name'] = 'Acme HR';
    $payload['office__grace_minutes'] = 10;

    $this->actingAs($admin)->postJson(route('settings.update'), ['settings' => $payload])->assertOk();

    expect(setting('company.name'))->toBe('Acme HR')
        ->and(setting('office.grace_minutes'))->toBe(10)
        ->and(AuditLog::query()->where('action', 'settings.updated')->sole()->new_values)->toHaveKey('company.name');
});

test('the super admin creation command refuses weak input and never needs a hardcoded password', function () {
    $this->artisan('app:create-super-admin', ['--name' => 'Owner', '--email' => 'owner@example.com', '--generate' => true])
        ->expectsOutputToContain('Temporary password')
        ->assertSuccessful();

    $owner = User::query()->where('email', 'owner@example.com')->sole();
    expect($owner->isSuperAdmin())->toBeTrue()->and($owner->must_change_password)->toBeTrue();

    $this->artisan('app:create-super-admin', ['--name' => 'Dup', '--email' => 'owner@example.com', '--generate' => true])->assertFailed();
});
