<?php

namespace Database\Seeders;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\EmploymentType;
use App\Enums\HolidayType;
use App\Enums\NoticeStatus;
use App\Models\ApplicationType;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\Notice;
use App\Models\Office;
use App\Models\PayrollPeriod;
use App\Models\Role;
use App\Models\SalaryComponent;
use App\Models\User;
use App\Services\ApplicationWorkflowService;
use App\Services\AttendanceCalculationService;
use App\Services\EmployeeService;
use App\Services\LeaveService;
use App\Services\PayrollService;
use App\Services\SalaryStructureService;
use App\Services\SettingsService;
use App\Services\ShiftResolutionService;
use App\Services\WorkCalendarService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * OPTIONAL demo data for local evaluation only. Never run in production.
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Demo accounts share one password taken from DEMO_PASSWORD (or a random one printed once).
 * The demo office network authorizes 127.0.0.1 and ::1 so attendance works on localhost.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoSeeder refuses to run in production.');

            return;
        }

        $this->call(DatabaseSeeder::class);

        $password = (string) (env('DEMO_PASSWORD') ?: Str::password(12, symbols: false));
        $settings = app(SettingsService::class);
        $settings->set(['company.name' => 'Demo Company Ltd.', 'company.address' => "House 1, Road 2\nDhaka 1212, Bangladesh"]);

        $admin = User::query()->firstOrCreate(['email' => 'admin@demo.test'], ['name' => 'Demo Super Admin', 'password' => Hash::make($password)]);
        $admin->roles()->syncWithoutDetaching(Role::query()->where('slug', 'super-admin')->pluck('id'));

        $office = Office::query()->firstOrCreate(['code' => 'HQ'], ['name' => 'Head Office', 'address' => 'Dhaka', 'is_active' => true]);
        $office->networks()->firstOrCreate(['cidr' => '127.0.0.1/32'], ['name' => 'Localhost (demo only)', 'ip_version' => 4, 'is_active' => true, 'created_by' => $admin->id]);
        $office->networks()->firstOrCreate(['cidr' => '::1/128'], ['name' => 'Localhost IPv6 (demo only)', 'ip_version' => 6, 'is_active' => true, 'created_by' => $admin->id]);
        Office::query()->firstOrCreate(['code' => 'CTG'], ['name' => 'Chattogram Branch', 'is_active' => true]);

        $departments = collect(['ENG' => 'Engineering', 'FIN' => 'Finance', 'HR' => 'Human Resources', 'OPS' => 'Operations'])
            ->map(fn ($name, $code) => Department::query()->firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]));

        $designations = collect(['Software Engineer', 'Senior Engineer', 'Accountant', 'HR Executive', 'Operations Officer', 'Manager'])
            ->mapWithKeys(fn ($name) => [$name => Designation::query()->firstOrCreate(['name' => $name, 'department_id' => null], ['is_active' => true])]);

        auth()->login($admin);
        $employeeService = app(EmployeeService::class);
        $people = [
            ['Ayesha Rahman', 'hr@demo.test', 'HR', 'HR Executive', ['hr-manager'], 'female', '45000'],
            ['Kamal Hossain', 'accounts@demo.test', 'FIN', 'Accountant', ['accounts-manager'], 'male', '50000'],
            ['Nusrat Jahan', 'manager@demo.test', 'ENG', 'Manager', ['department-manager'], 'female', '90000'],
            ['Rafiq Ahmed', 'employee@demo.test', 'ENG', 'Software Engineer', [], 'male', '40000'],
            ['Sadia Islam', 'sadia@demo.test', 'ENG', 'Senior Engineer', [], 'female', '60000'],
            ['Tanvir Hasan', 'tanvir@demo.test', 'OPS', 'Operations Officer', [], 'male', '32000'],
            ['Farhana Akter', 'farhana@demo.test', 'FIN', 'Accountant', [], 'female', '38000'],
            ['Imran Chowdhury', 'imran@demo.test', 'OPS', 'Operations Officer', [], 'male', '30000'],
        ];

        $employees = collect();

        foreach ($people as [$name, $email, $dept, $designation, $roles, $gender, $basic]) {
            $employee = Employee::query()->where('email', $email)->first();

            if (! $employee) {
                $employee = $employeeService->create([
                    'full_name' => $name, 'email' => $email, 'phone' => '01'.random_int(300000000, 999999999),
                    'gender' => $gender, 'department_id' => $departments[$dept]->id, 'designation_id' => $designations[$designation]->id,
                    'office_id' => $office->id, 'employment_type' => EmploymentType::Permanent->value,
                    'joining_date' => now()->subYears(2)->startOfYear()->toDateString(), 'status' => 'active',
                    'payment_method' => 'bank_transfer', 'bank_name' => 'Demo Bank', 'bank_account_number' => (string) random_int(1000000000, 9999999999),
                ], null, $admin)['employee'];

                $employee->user->forceFill(['password' => Hash::make($password), 'must_change_password' => false])->save();
                $employee->user->roles()->syncWithoutDetaching(Role::query()->whereIn('slug', $roles)->pluck('id'));

                app(SalaryStructureService::class)->create($employee, $employee->joining_date->toDateString(), Money::toMinor($basic), [
                    ['salary_component_id' => SalaryComponent::query()->where('code', 'HRA')->value('id'), 'calculation_type' => 'percentage_of_basic', 'amount' => 0, 'percentage_bps' => 5000],
                    ['salary_component_id' => SalaryComponent::query()->where('code', 'MEDICAL')->value('id'), 'calculation_type' => 'fixed', 'amount' => 150000, 'percentage_bps' => 0],
                    ['salary_component_id' => SalaryComponent::query()->where('code', 'TRANSPORT')->value('id'), 'calculation_type' => 'fixed', 'amount' => 200000, 'percentage_bps' => 0],
                ], $admin, 'initial', 'Demo structure');
            }

            $employees->push($employee);
        }

        User::query()->where('email', 'manager@demo.test')->first()?->managedDepartments()->syncWithoutDetaching([$departments['ENG']->id]);

        Holiday::query()->firstOrCreate(['name' => 'Victory Day', 'start_date' => now()->year.'-12-16'], ['end_date' => now()->year.'-12-16', 'type' => HolidayType::Public]);
        Holiday::query()->firstOrCreate(['name' => 'Demo Company Day', 'start_date' => now()->addDays(12)->toDateString()], ['end_date' => now()->addDays(12)->toDateString(), 'type' => HolidayType::Company]);

        $this->seedAttendance($employees);
        $this->seedRequests($employees);

        Notice::query()->firstOrCreate(['title' => 'Welcome to the new HR portal'], [
            'body' => "Sign in and out from the office network using the attendance card.\nApply for leave and track payslips from anywhere.",
            'type' => 'general', 'priority' => 'high', 'status' => NoticeStatus::Published, 'publish_at' => now(), 'target_all' => true, 'notified_at' => now(), 'created_by' => $admin->id,
        ]);

        $payroll = app(PayrollService::class);
        $last = now()->subMonthNoOverflow();

        if (! PayrollPeriod::query()->where(['year' => $last->year, 'month' => $last->month])->exists()) {
            $period = $payroll->createPeriod($last->year, $last->month, $admin);
            $payroll->generate($period, $admin);
        }

        auth()->logout();

        $this->command?->info('Demo data ready. Accounts: admin@, hr@, accounts@, manager@, employee@demo.test');
        $this->command?->warn("Demo password (all accounts): {$password}");
    }

    /**
     * @param  Collection<int, Employee>  $employees
     */
    private function seedAttendance($employees): void
    {
        $calendar = app(WorkCalendarService::class);
        $shifts = app(ShiftResolutionService::class);
        $calculator = app(AttendanceCalculationService::class);
        $tz = (string) setting('company.timezone');

        foreach ($employees as $employee) {
            foreach (CarbonPeriod::create(now()->subDays(45)->toDateString(), now()->subDay()->toDateString()) as $date) {
                $date = CarbonImmutable::parse($date->toDateString(), $tz);

                if (Attendance::query()->where('employee_id', $employee->id)->whereDate('work_date', $date->toDateString())->exists()) {
                    continue;
                }

                $shift = $shifts->resolve($employee, $date);
                $nonWorking = $calendar->nonWorkingStatus($employee, $date);
                $schedule = $shifts->schedule($shift, $date);
                $attendance = new Attendance([
                    'employee_id' => $employee->id, 'work_date' => $date->toDateString(), 'shift_id' => $shift->id,
                    'shift_snapshot' => $shift->snapshot(), 'scheduled_start_at' => $schedule['start'], 'scheduled_end_at' => $schedule['end'],
                ]);

                $roll = random_int(1, 100);

                if ($nonWorking || $roll <= 5) {
                    $attendance->status = $nonWorking ?? AttendanceStatus::Absent;
                    $attendance->sign_in_method = AttendanceMethod::System;
                } else {
                    $attendance->sign_in_at = $schedule['start']->addMinutes(random_int(-20, $roll > 85 ? 45 : 12));
                    $attendance->sign_out_at = $schedule['end']->addMinutes(random_int(-30, 90));
                    $attendance->sign_in_method = AttendanceMethod::OfficeNetwork;
                    $attendance->sign_out_method = AttendanceMethod::OfficeNetwork;
                    $attendance->sign_in_ip = '127.0.0.1';
                    $calculator->evaluate($attendance, true);

                    if ($attendance->overtime_minutes > 0 && random_int(0, 1)) {
                        $attendance->approved_overtime_minutes = $attendance->overtime_minutes;
                    }
                }

                $attendance->save();
            }
        }
    }

    /**
     * @param  Collection<int, Employee>  $employees
     */
    private function seedRequests($employees): void
    {
        $workflow = app(ApplicationWorkflowService::class);
        $leave = app(LeaveService::class);
        $rafiq = $employees->firstWhere('email', 'employee@demo.test');
        $sadia = $employees->firstWhere('email', 'sadia@demo.test');

        if ($rafiq->applications()->exists()) {
            return;
        }

        $casual = LeaveType::query()->where('code', 'EL')->first();
        $start = now()->addDays(7);

        while (in_array($start->dayOfWeek, [5, 6], true)) {
            $start = $start->addDay();
        }

        $leave->submit($rafiq, ['leave_type_id' => $casual->id, 'start_date' => $start->toDateString(), 'end_date' => $start->toDateString(), 'day_part' => 'full', 'reason' => 'Family program'], null, $rafiq->user);

        $workflow->submit($sadia, ApplicationType::query()->where('code', 'equipment')->first(), ['subject' => 'New laptop', 'description' => 'Current laptop battery has failed.'], ['item' => 'Laptop'], [], $sadia->user);
        $workflow->submit($rafiq, ApplicationType::query()->where('code', 'employment_certificate')->first(), ['subject' => 'Certificate for bank loan', 'description' => null], ['purpose' => 'Bank'], [], $rafiq->user);
    }
}
