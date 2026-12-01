<?php

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceAttempt;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceException;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

beforeEach(function () {
    // Trusted proxies are static on the Symfony request; reset so each test starts trusting nobody.
    SymfonyRequest::setTrustedProxies([], SymfonyRequest::HEADER_X_FORWARDED_FOR);
    travelToLocal('2026-12-07 09:05:00'); // Monday, a working day for the seeded default shift.
});

function signIn(Employee $employee, ?string $ip = OFFICE_IP, array $headers = []): TestResponse
{
    return test()->actingAs($employee->user->fresh())
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->withHeaders($headers)
        ->postJson(route('my.attendance.sign-in'));
}

function signOut(Employee $employee, ?string $ip = OFFICE_IP): TestResponse
{
    return test()->actingAs($employee->user->fresh())
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson(route('my.attendance.sign-out'));
}

test('an employee on an authorized office IP signs in with a server timestamp', function () {
    $employee = employeeWithAccount();

    signIn($employee)->assertOk()->assertJsonPath('state.attendance.status', AttendanceStatus::Present->label());

    $attendance = Attendance::query()->where('employee_id', $employee->id)->sole();
    expect($attendance->work_date->toDateString())->toBe('2026-12-07')
        ->and($attendance->sign_in_at->equalTo(now()))->toBeTrue()
        ->and($attendance->sign_in_ip)->toBe(OFFICE_IP)
        ->and($attendance->sign_in_method)->toBe(AttendanceMethod::OfficeNetwork)
        ->and($attendance->shift_snapshot['start_time'])->toBe('09:00')
        ->and(AttendanceAttempt::query()->where('result', 'allowed')->count())->toBe(1);
});

test('client supplied time or IP fields are ignored', function () {
    $employee = employeeWithAccount();

    test()->actingAs($employee->user)->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->postJson(route('my.attendance.sign-in'), ['ip' => OFFICE_IP, 'time' => '2026-12-07 08:00:00'])
        ->assertUnprocessable()->assertJsonPath('reason', 'network_unauthorized');

    expect(Attendance::query()->count())->toBe(0);
});

test('sign in from an unauthorized network is blocked and logged', function () {
    $employee = employeeWithAccount();

    signIn($employee, '198.51.100.7')->assertUnprocessable()->assertJsonPath('reason', 'network_unauthorized');

    expect(Attendance::query()->count())->toBe(0)
        ->and(AttendanceAttempt::query()->where(['result' => 'denied', 'reason' => 'network_unauthorized', 'ip_address' => '198.51.100.7'])->exists())->toBeTrue();
});

test('attendance fails closed when the office has no network configured', function () {
    $employee = employeeWithAccount([], null);

    signIn($employee)->assertUnprocessable()->assertJsonPath('reason', 'network_unverifiable');
    test()->actingAs($employee->user)->getJson(route('my.attendance.status'))->assertJsonPath('state.network.status', 'unverifiable');
});

test('inactive networks and inactive offices do not authorize attendance', function () {
    $employee = employeeWithAccount();
    $employee->office->networks()->update(['is_active' => false]);

    signIn($employee)->assertJsonPath('reason', 'network_unverifiable');

    $employee->office->networks()->update(['is_active' => true]);
    $employee->office->update(['is_active' => false]);

    signIn($employee)->assertJsonPath('reason', 'network_unverifiable');
});

test('a CIDR range authorizes every address inside it', function () {
    $employee = employeeWithAccount([], '203.0.113.64/28');

    signIn($employee, '203.0.113.80')->assertUnprocessable();
    signIn($employee, '203.0.113.79')->assertOk();
});

test('IPv6 office networks are matched', function () {
    $employee = employeeWithAccount([], '2001:db8:abcd::/48');

    signIn($employee, '2001:db8:ffff::1')->assertUnprocessable();
    signIn($employee, '2001:db8:abcd:12::5')->assertOk();
});

test('a spoofed X-Forwarded-For header from an untrusted client is ignored', function () {
    $employee = employeeWithAccount();

    signIn($employee, '198.51.100.7', ['X-Forwarded-For' => OFFICE_IP])
        ->assertUnprocessable()->assertJsonPath('reason', 'network_unauthorized');
});

test('the forwarded client IP is used only when the proxy is explicitly trusted', function () {
    config(['trustedproxy.proxies' => '10.0.0.1']);
    $employee = employeeWithAccount();

    signIn($employee, '10.0.0.1', ['X-Forwarded-For' => OFFICE_IP])->assertOk();
    expect(Attendance::query()->sole()->sign_in_ip)->toBe(OFFICE_IP);
});

test('an invalid IP range is rejected when saving an office network', function () {
    $admin = userWithRoles('super-admin');
    $office = Office::factory()->create();

    $this->actingAs($admin)->postJson(route('offices.networks.store', $office), ['name' => 'Bad', 'cidr' => '10.0.0.0/4'])
        ->assertUnprocessable()->assertJsonValidationErrors('cidr');
    $this->actingAs($admin)->postJson(route('offices.networks.store', $office), ['name' => 'Bad', 'cidr' => '300.1.1.1'])
        ->assertUnprocessable()->assertJsonValidationErrors('cidr');
    $this->actingAs($admin)->postJson(route('offices.networks.store', $office), ['name' => 'Good', 'cidr' => '203.0.113.77/28'])
        ->assertOk();

    expect($office->networks()->sole()->cidr)->toBe('203.0.113.64/28');
});

test('use current public IP reports the server-detected address', function () {
    $admin = userWithRoles('super-admin');
    $office = Office::factory()->create();

    $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->getJson(route('offices.networks.current-ip', $office))
        ->assertJson(['ip' => '203.0.113.5', 'cidr' => '203.0.113.5/32', 'already_authorized' => false]);
});

test('signing in twice for the same work day is rejected', function () {
    $employee = employeeWithAccount();

    signIn($employee)->assertOk();
    signIn($employee)->assertUnprocessable()->assertJsonPath('reason', 'already_signed_in');

    expect(Attendance::query()->count())->toBe(1);
});

test('a concurrent request holding the attendance lock is refused', function () {
    $employee = employeeWithAccount();
    $lock = Cache::lock('attendance-action:'.$employee->id, 10);
    $lock->get();

    signIn($employee)->assertStatus(429)->assertJsonPath('reason', 'in_progress');
    $lock->release();

    signIn($employee)->assertOk();
});

test('the database rejects a second attendance row for the same employee and day', function () {
    $employee = employeeWithAccount();
    Attendance::query()->create(['employee_id' => $employee->id, 'work_date' => '2026-12-07', 'status' => AttendanceStatus::Absent]);

    Attendance::query()->create(['employee_id' => $employee->id, 'work_date' => '2026-12-07', 'status' => AttendanceStatus::Absent]);
})->throws(UniqueConstraintViolationException::class);

test('sign out without signing in is rejected', function () {
    $employee = employeeWithAccount();

    signOut($employee)->assertUnprocessable()->assertJsonPath('reason', 'not_signed_in');
});

test('lateness respects the grace period boundary', function (string $time, bool $late, int $minutes) {
    travelToLocal('2026-12-07 '.$time);
    $employee = employeeWithAccount();

    signIn($employee)->assertOk();

    $attendance = Attendance::query()->sole();
    expect($attendance->is_late)->toBe($late)
        ->and($attendance->late_minutes)->toBe($minutes)
        ->and($attendance->status)->toBe($late ? AttendanceStatus::Late : AttendanceStatus::Present);
})->with([
    'on time' => ['08:55:00', false, 0],
    'exactly at grace end' => ['09:15:00', false, 0],
    'one second after grace' => ['09:15:01', true, 15],
    'well after grace' => ['09:40:00', true, 40],
]);

test('early departure, worked duration and overtime eligibility are calculated on sign out', function (string $out, int $worked, int $early, int $overtime, AttendanceStatus $status) {
    travelToLocal('2026-12-07 09:00:00');
    $employee = employeeWithAccount();
    signIn($employee)->assertOk();

    travelToLocal('2026-12-07 '.$out);
    signOut($employee)->assertOk();

    $attendance = Attendance::query()->sole();
    expect($attendance->worked_minutes)->toBe($worked)
        ->and($attendance->early_departure_minutes)->toBe($early)
        ->and($attendance->is_early_departure)->toBe($early > 0)
        ->and($attendance->overtime_minutes)->toBe($overtime)
        ->and($attendance->approved_overtime_minutes)->toBe(0)
        ->and($attendance->status)->toBe($status);
})->with([
    'left an hour early' => ['17:00:00', 480, 60, 0, AttendanceStatus::Present],
    'half day' => ['12:00:00', 180, 360, 0, AttendanceStatus::HalfDay],
    'within overtime threshold' => ['18:20:00', 560, 0, 0, AttendanceStatus::Present],
    'beyond overtime threshold' => ['19:00:00', 600, 0, 60, AttendanceStatus::Present],
]);

test('signing out twice is rejected', function () {
    $employee = employeeWithAccount();
    signIn($employee);
    travelToLocal('2026-12-07 18:00:00');
    signOut($employee)->assertOk();

    signOut($employee)->assertUnprocessable()->assertJsonPath('reason', 'already_signed_out');
});

test('overnight shifts keep the attendance on the shift start date', function () {
    $employee = employeeWithAccount();
    $night = Shift::factory()->overnight()->create();
    $employee->shiftAssignments()->create(['shift_id' => $night->id, 'effective_from' => '2026-12-01']);

    travelToLocal('2026-12-07 22:05:00');
    signIn($employee)->assertOk();

    travelToLocal('2026-12-08 06:10:00');
    signOut($employee)->assertOk();

    $attendance = Attendance::query()->sole();
    expect($attendance->work_date->toDateString())->toBe('2026-12-07')
        ->and($attendance->worked_minutes)->toBe(485)
        ->and($attendance->is_late)->toBeFalse()
        ->and($attendance->scheduled_end_at->equalTo(CarbonImmutable::parse('2026-12-08 06:00', 'Asia/Dhaka')))->toBeTrue();
});

test('a late sign in after midnight belongs to the previous night shift', function () {
    $employee = employeeWithAccount();
    $night = Shift::factory()->overnight()->create();
    $employee->shiftAssignments()->create(['shift_id' => $night->id, 'effective_from' => '2026-12-01']);

    travelToLocal('2026-12-08 00:30:00');
    signIn($employee)->assertOk();

    $attendance = Attendance::query()->sole();
    expect($attendance->work_date->toDateString())->toBe('2026-12-07')
        ->and($attendance->late_minutes)->toBe(150);
});

test('missing sign outs are flagged incomplete without inventing a time', function () {
    $employee = employeeWithAccount();
    signIn($employee)->assertOk();

    travelToLocal('2026-12-08 03:00:00'); // 18:00 + 8h window has passed
    $this->artisan('attendance:flag-missing-sign-outs')->assertSuccessful();

    $attendance = Attendance::query()->sole();
    expect($attendance->status)->toBe(AttendanceStatus::Incomplete)
        ->and($attendance->sign_out_at)->toBeNull();

    signOut($employee)->assertUnprocessable()->assertJsonPath('reason', 'not_signed_in');
});

test('an approved remote work exception allows attendance off the office network', function () {
    $employee = employeeWithAccount();
    AttendanceException::query()->create([
        'employee_id' => $employee->id, 'type' => AttendanceException::TYPE_REMOTE,
        'start_date' => '2026-12-07', 'end_date' => '2026-12-07',
    ]);

    signIn($employee, '198.51.100.7')->assertOk();

    expect(Attendance::query()->sole()->sign_in_method)->toBe(AttendanceMethod::RemoteException);
});

test('a revoked or expired exception does not allow remote attendance', function () {
    $employee = employeeWithAccount();
    AttendanceException::query()->create([
        'employee_id' => $employee->id, 'type' => AttendanceException::TYPE_REMOTE,
        'start_date' => '2026-12-01', 'end_date' => '2026-12-06',
    ]);
    AttendanceException::query()->create([
        'employee_id' => $employee->id, 'type' => AttendanceException::TYPE_REMOTE,
        'start_date' => '2026-12-07', 'end_date' => '2026-12-07', 'revoked_at' => now(),
    ]);

    signIn($employee, '198.51.100.7')->assertUnprocessable();
});

test('suspended or resigned employees cannot record attendance', function () {
    $employee = employeeWithAccount(['status' => 'suspended']);

    signIn($employee)->assertForbidden()->assertJsonPath('reason', 'inactive_employee');
});

test('the employee portal remains available outside the office network', function () {
    $employee = employeeWithAccount();

    $this->actingAs($employee->user)->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->get(route('dashboard'))->assertOk()->assertSee(__('Unauthorized Network'));
    $this->actingAs($employee->user)->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->get(route('my.applications.index'))->assertOk();
});

test('an approved attendance correction updates the record and preserves the original', function () {
    $employee = employeeWithAccount();
    signIn($employee)->assertOk();
    travelToLocal('2026-12-08 10:00:00');

    $this->actingAs($employee->user)->postJson(route('my.attendance.corrections.store'), [
        'work_date' => '2026-12-07', 'type' => 'forgot_sign_out', 'sign_out_time' => '18:05', 'reason' => 'Forgot to sign out',
    ])->assertOk();

    $correction = AttendanceCorrection::query()->sole();
    $hr = userWithRoles('hr-manager');

    $this->actingAs($hr)->postJson(route('applications.approve', $correction->application))->assertOk();

    $attendance = Attendance::query()->sole();
    $correction->refresh();
    expect($attendance->sign_out_at->equalTo(CarbonImmutable::parse('2026-12-07 18:05', 'Asia/Dhaka')))->toBeTrue()
        ->and($attendance->is_corrected)->toBeTrue()
        ->and($attendance->worked_minutes)->toBe(540)
        ->and($correction->status->value)->toBe('approved')
        ->and($correction->original_values['sign_out_at'])->toBeNull()
        ->and($correction->original_values['sign_in_at'])->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'attendance.corrected')->exists())->toBeTrue();
});

test('a rejected correction leaves attendance untouched', function () {
    $employee = employeeWithAccount();
    signIn($employee)->assertOk();
    travelToLocal('2026-12-08 10:00:00');
    $this->actingAs($employee->user)->postJson(route('my.attendance.corrections.store'), [
        'work_date' => '2026-12-07', 'type' => 'forgot_sign_out', 'sign_out_time' => '18:05', 'reason' => 'Forgot',
    ])->assertOk();
    $correction = AttendanceCorrection::query()->sole();

    $this->actingAs(userWithRoles('hr-manager'))->postJson(route('applications.reject', $correction->application), ['remarks' => 'No evidence'])->assertOk();

    expect(Attendance::query()->sole()->sign_out_at)->toBeNull()
        ->and($correction->fresh()->status->value)->toBe('rejected');
});

test('HR manual adjustments require a reason and cannot target their own attendance', function () {
    $employee = employeeWithAccount();
    $hr = userWithRoles('hr-manager', true);

    $this->actingAs($hr)->postJson(route('attendance.adjust', $employee), ['work_date' => '2026-12-07', 'type' => 'other', 'sign_in_time' => '09:00'])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');

    $this->actingAs($hr)->postJson(route('attendance.adjust', $employee), ['work_date' => '2026-12-07', 'type' => 'other', 'sign_in_time' => '09:00', 'reason' => 'Biometric outage'])
        ->assertOk();
    expect(Attendance::query()->where('employee_id', $employee->id)->sole()->is_corrected)->toBeTrue();

    $this->actingAs($hr)->postJson(route('attendance.adjust', $hr->employee), ['work_date' => '2026-12-07', 'type' => 'other', 'sign_in_time' => '09:00', 'reason' => 'Self'])
        ->assertUnprocessable();
});
