<?php

namespace Database\Seeders;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\EmploymentType;
use App\Enums\HolidayType;
use App\Enums\NoticePriority;
use App\Enums\NoticeStatus;
use App\Enums\NoticeType;
use App\Models\Application;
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
use App\Services\SalaryAdvanceService;
use App\Services\SalaryPaymentService;
use App\Services\SalaryStructureService;
use App\Services\SettingsService;
use App\Services\ShiftResolutionService;
use App\Services\WorkCalendarService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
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
 * Every demo account uses the password in DEMO_PASSWORD (or a random one, printed once).
 * The Head Office network authorizes 127.0.0.1 and ::1 so attendance works on localhost.
 */
class DemoSeeder extends Seeder
{
    private User $admin;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoSeeder refuses to run in production.');

            return;
        }

        $this->call(DatabaseSeeder::class);

        $password = (string) (env('DEMO_PASSWORD') ?: Str::password(12, symbols: false));

        app(SettingsService::class)->set([
            'company.name' => 'Nexus Technologies Ltd.',
            'company.address' => "House 42, Road 11, Banani\nDhaka 1213, Bangladesh",
            'company.phone' => '+880 2 5501 0000',
            'company.email' => 'hr@nexus.test',
        ]);

        $this->admin = User::query()->firstOrCreate(['email' => 'admin@demo.test'], ['name' => 'System Administrator', 'password' => Hash::make($password)]);
        $this->admin->forceFill(['password' => Hash::make($password), 'must_change_password' => false, 'is_active' => true])->save();
        $this->admin->roles()->syncWithoutDetaching(Role::query()->where('slug', 'super-admin')->pluck('id'));
        auth()->login($this->admin);

        [$hq, $branch] = $this->offices();
        $departments = $this->departments();
        $designations = $this->designations();
        $employees = $this->employees($password, $hq, $branch, $departments, $designations);

        $this->holidays();
        $this->leaveHistory($employees);
        $this->attendance($employees);
        $this->payroll($employees);
        $this->pendingRequests($employees);
        $this->notices();

        auth()->logout();

        $this->command?->newLine();
        $this->command?->info('Demo data ready. Sign in at /login with any account below:');
        $this->command?->table(['Role', 'Email'], [
            ['Super Admin', 'admin@demo.test'],
            ['HR Manager', 'hr@demo.test'],
            ['Accounts Manager', 'accounts@demo.test'],
            ['Department Manager (Engineering)', 'manager@demo.test'],
            ['Employee', 'employee@demo.test'],
            ['Employee (branch office)', 'branch@demo.test'],
        ]);
        $this->command?->warn("Password for all demo accounts: {$password}");
    }

    /**
     * @return array{0: Office, 1: Office}
     */
    private function offices(): array
    {
        $hq = Office::query()->firstOrCreate(['code' => 'HQ'], ['name' => 'Head Office (Banani)', 'address' => 'Banani, Dhaka', 'phone' => '+880 2 5501 0000', 'is_active' => true]);
        $hq->networks()->firstOrCreate(['cidr' => '127.0.0.1/32'], ['name' => 'Localhost (demo only)', 'ip_version' => 4, 'is_active' => true, 'created_by' => $this->admin->id]);
        $hq->networks()->firstOrCreate(['cidr' => '::1/128'], ['name' => 'Localhost IPv6 (demo only)', 'ip_version' => 6, 'is_active' => true, 'created_by' => $this->admin->id]);
        $hq->networks()->firstOrCreate(['cidr' => '203.0.113.0/28'], ['name' => 'Primary ISP (example)', 'ip_version' => 4, 'is_active' => true, 'created_by' => $this->admin->id]);

        $branch = Office::query()->firstOrCreate(['code' => 'CTG'], ['name' => 'Chattogram Branch', 'address' => 'Agrabad, Chattogram', 'is_active' => true]);
        $branch->networks()->firstOrCreate(['cidr' => '198.51.100.24/32'], ['name' => 'Branch ISP (example)', 'ip_version' => 4, 'is_active' => true, 'created_by' => $this->admin->id]);

        return [$hq, $branch];
    }

    /**
     * @return Collection<string, Department>
     */
    private function departments(): Collection
    {
        return collect([
            'ENG' => 'Engineering', 'FIN' => 'Finance & Accounts', 'HR' => 'Human Resources',
            'OPS' => 'Operations', 'SAL' => 'Sales & Marketing',
        ])->map(fn ($name, $code) => Department::query()->firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]));
    }

    /**
     * @return Collection<string, Designation>
     */
    private function designations(): Collection
    {
        return collect([
            'Chief Technology Officer' => 9, 'Engineering Manager' => 7, 'Senior Software Engineer' => 5, 'Software Engineer' => 4,
            'QA Engineer' => 4, 'HR Manager' => 7, 'HR Executive' => 3, 'Finance Manager' => 7, 'Accountant' => 4,
            'Operations Manager' => 7, 'Operations Officer' => 3, 'Sales Executive' => 3, 'Marketing Specialist' => 4, 'Intern' => 1,
        ])->mapWithKeys(fn ($grade, $name) => [$name => Designation::query()->firstOrCreate(['name' => $name, 'department_id' => null], ['grade' => $grade, 'is_active' => true])]);
    }

    /**
     * @param  Collection<string, Department>  $departments
     * @param  Collection<string, Designation>  $designations
     * @return Collection<string, Employee> keyed by email
     */
    private function employees(string $password, Office $hq, Office $branch, Collection $departments, Collection $designations): Collection
    {
        // name, email, dept, designation, roles, gender, blood, basic, type, joined, office
        $people = [
            ['Ayesha Rahman', 'hr@demo.test', 'HR', 'HR Manager', ['hr-manager'], 'female', 'B+', '85000', 'permanent', '2021-03-01', 'HQ'],
            ['Kamal Hossain', 'accounts@demo.test', 'FIN', 'Finance Manager', ['accounts-manager'], 'male', 'O+', '90000', 'permanent', '2020-07-15', 'HQ'],
            ['Nusrat Jahan', 'manager@demo.test', 'ENG', 'Engineering Manager', ['department-manager'], 'female', 'A+', '140000', 'permanent', '2019-01-10', 'HQ'],
            ['Rafiq Ahmed', 'employee@demo.test', 'ENG', 'Software Engineer', [], 'male', 'AB+', '55000', 'permanent', '2023-02-01', 'HQ'],
            ['Sadia Islam', 'sadia@demo.test', 'ENG', 'Senior Software Engineer', [], 'female', 'O-', '95000', 'permanent', '2021-09-01', 'HQ'],
            ['Arif Chowdhury', 'arif@demo.test', 'ENG', 'Software Engineer', [], 'male', 'B-', '60000', 'permanent', '2022-05-15', 'HQ'],
            ['Mehedi Hasan', 'mehedi@demo.test', 'ENG', 'QA Engineer', [], 'male', 'A-', '48000', 'probationary', '2026-09-01', 'HQ'],
            ['Tasnim Akter', 'tasnim@demo.test', 'ENG', 'Intern', [], 'female', null, '15000', 'intern', '2026-11-16', 'HQ'],
            ['Farhana Begum', 'farhana@demo.test', 'FIN', 'Accountant', [], 'female', 'B+', '45000', 'permanent', '2022-01-03', 'HQ'],
            ['Shakil Ahmed', 'shakil@demo.test', 'HR', 'HR Executive', [], 'male', 'O+', '38000', 'permanent', '2023-06-01', 'HQ'],
            ['Tanvir Hasan', 'tanvir@demo.test', 'OPS', 'Operations Manager', [], 'male', 'A+', '80000', 'permanent', '2020-11-01', 'HQ'],
            ['Imran Kabir', 'imran@demo.test', 'OPS', 'Operations Officer', [], 'male', 'B+', '32000', 'contractual', '2024-04-01', 'HQ'],
            ['Nadia Sultana', 'nadia@demo.test', 'SAL', 'Marketing Specialist', [], 'female', 'AB-', '52000', 'permanent', '2022-10-10', 'HQ'],
            ['Jahid Hossain', 'branch@demo.test', 'SAL', 'Sales Executive', [], 'male', 'O+', '35000', 'permanent', '2023-08-01', 'CTG'],
            ['Rumana Parvin', 'rumana@demo.test', 'OPS', 'Operations Officer', [], 'female', 'A+', '30000', 'part_time', '2024-01-15', 'CTG'],
        ];

        $service = app(EmployeeService::class);
        $components = SalaryComponent::query()->pluck('id', 'code');
        $result = collect();

        foreach ($people as [$name, $email, $dept, $designation, $roles, $gender, $blood, $basic, $type, $joined, $officeCode]) {
            $employee = Employee::query()->where('email', $email)->first();

            if (! $employee) {
                $employee = $service->create([
                    'full_name' => $name, 'email' => $email, 'phone' => '017'.random_int(10000000, 99999999),
                    'gender' => $gender, 'blood_group' => $blood, 'date_of_birth' => now()->subYears(random_int(22, 45))->subDays(random_int(0, 360))->toDateString(),
                    'present_address' => 'Dhaka, Bangladesh', 'permanent_address' => 'Bangladesh',
                    'emergency_contact_name' => 'Family contact', 'emergency_contact_phone' => '018'.random_int(10000000, 99999999), 'emergency_contact_relation' => 'Spouse',
                    'department_id' => $departments[$dept]->id, 'designation_id' => $designations[$designation]->id,
                    'office_id' => $officeCode === 'HQ' ? $hq->id : $branch->id,
                    'employment_type' => EmploymentType::from($type)->value, 'joining_date' => $joined,
                    'probation_months' => $type === 'probationary' ? 6 : 0, 'status' => 'active',
                    'payment_method' => 'bank_transfer', 'bank_name' => 'Dutch-Bangla Bank', 'bank_branch' => 'Banani',
                    'bank_account_name' => $name, 'bank_account_number' => (string) random_int(1000000000000, 9999999999999),
                ], null, $this->admin)['employee'];

                app(SalaryStructureService::class)->create($employee, $joined, Money::toMinor($basic), [
                    ['salary_component_id' => $components['HRA'], 'calculation_type' => 'percentage_of_basic', 'amount' => 0, 'percentage_bps' => 5000],
                    ['salary_component_id' => $components['MEDICAL'], 'calculation_type' => 'fixed', 'amount' => 150000, 'percentage_bps' => 0],
                    ['salary_component_id' => $components['TRANSPORT'], 'calculation_type' => 'fixed', 'amount' => 250000, 'percentage_bps' => 0],
                ], $this->admin, 'initial', 'Offer letter');
            }

            $employee->user->forceFill(['password' => Hash::make($password), 'must_change_password' => false, 'is_active' => true])->save();
            $employee->user->roles()->syncWithoutDetaching(Role::query()->whereIn('slug', $roles)->pluck('id'));
            $result[$email] = $employee;
        }

        // Reporting lines and department managers.
        $manager = $result['manager@demo.test'];
        foreach (['employee@demo.test', 'sadia@demo.test', 'arif@demo.test', 'mehedi@demo.test', 'tasnim@demo.test'] as $email) {
            $result[$email]->update(['reporting_manager_id' => $manager->id]);
        }
        $manager->user->managedDepartments()->syncWithoutDetaching([$departments['ENG']->id]);
        $result['tanvir@demo.test']->user->roles()->syncWithoutDetaching(Role::query()->where('slug', 'department-manager')->pluck('id'));
        $result['tanvir@demo.test']->user->managedDepartments()->syncWithoutDetaching([$departments['OPS']->id]);

        return $result;
    }

    private function holidays(): void
    {
        $year = now()->year;

        foreach ([
            ['International Mother Language Day', "{$year}-02-21", "{$year}-02-21", HolidayType::Public],
            ['Independence Day', "{$year}-03-26", "{$year}-03-26", HolidayType::Public],
            ['Bengali New Year', "{$year}-04-14", "{$year}-04-14", HolidayType::Public],
            ['May Day', "{$year}-05-01", "{$year}-05-01", HolidayType::Public],
            ['National Mourning Day', "{$year}-08-15", "{$year}-08-15", HolidayType::Public],
            ['Victory Day', "{$year}-12-16", "{$year}-12-16", HolidayType::Public],
            ['Christmas Day', "{$year}-12-25", "{$year}-12-25", HolidayType::Religious],
            ['Company Foundation Day', now()->addDays(20)->toDateString(), now()->addDays(20)->toDateString(), HolidayType::Company],
        ] as [$name, $start, $end, $type]) {
            Holiday::query()->firstOrCreate(['name' => $name, 'start_date' => $start], ['end_date' => $end, 'type' => $type]);
        }
    }

    /**
     * Past leave that went through the real workflow (submitted by the employee, approved by HR).
     *
     * @param  Collection<string, Employee>  $employees
     */
    private function leaveHistory(Collection $employees): void
    {
        if (Application::query()->exists()) {
            return;
        }

        $leave = app(LeaveService::class);
        $workflow = app(ApplicationWorkflowService::class);
        $hr = $employees['hr@demo.test']->user;
        $casual = LeaveType::query()->where('code', 'CL')->first();
        $sick = LeaveType::query()->where('code', 'SL')->first();
        $unpaid = LeaveType::query()->where('code', 'UL')->first();
        $lastMonth = CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();

        $plan = [
            ['employee@demo.test', $casual, $this->workday($lastMonth->addDays(8)), 2, 'Family wedding'],
            ['sadia@demo.test', $sick, $this->workday($lastMonth->addDays(3)), 1, 'Fever'],
            ['imran@demo.test', $unpaid, $this->workday($lastMonth->addDays(14)), 2, 'Personal matter'],
            ['farhana@demo.test', $casual, $this->workday($lastMonth->addDays(20)), 1, 'Bank work'],
        ];

        foreach ($plan as [$email, $type, $start, $days, $reason]) {
            $employee = $employees[$email];
            $end = $start;

            for ($i = 1; $i < $days; $i++) {
                $end = $this->workday($end->addDay());
            }

            $request = $leave->submit($employee, [
                'leave_type_id' => $type->id, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
                'day_part' => 'full', 'reason' => $reason,
            ], null, $employee->user);

            $application = $request->application()->first();

            // Department manager step first when one exists, then HR.
            while ($application->fresh()->status->isOpen()) {
                $approver = $workflow->approversFor($application->fresh())->first() ?? $hr;
                $workflow->approve($application->fresh(), $approver, 'Approved');
            }
        }
    }

    /**
     * @param  Collection<string, Employee>  $employees
     */
    private function attendance(Collection $employees): void
    {
        $calendar = app(WorkCalendarService::class);
        $shifts = app(ShiftResolutionService::class);
        $calculator = app(AttendanceCalculationService::class);
        $tz = (string) setting('company.timezone');
        $from = now()->subMonthsNoOverflow(2)->startOfMonth();

        foreach ($employees as $employee) {
            $start = $employee->joining_date->greaterThan($from) ? $employee->joining_date : $from;

            foreach (CarbonPeriod::create($start->toDateString(), now()->subDay()->toDateString()) as $date) {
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

                if ($nonWorking || $roll <= 3) {
                    $attendance->status = $nonWorking ?? AttendanceStatus::Absent;
                    $attendance->sign_in_method = AttendanceMethod::System;
                } else {
                    $attendance->sign_in_at = $schedule['start']->addMinutes(random_int(-25, $roll > 88 ? 50 : 12));
                    $attendance->sign_out_at = $roll === 4
                        ? $schedule['start']->addHours(5)
                        : $schedule['end']->addMinutes(random_int(-20, $roll > 80 ? 120 : 30));
                    $attendance->sign_in_method = AttendanceMethod::OfficeNetwork;
                    $attendance->sign_out_method = AttendanceMethod::OfficeNetwork;
                    $attendance->sign_in_ip = $attendance->sign_out_ip = '127.0.0.1';
                    $calculator->evaluate($attendance, true);

                    if ($attendance->overtime_minutes >= 60 && random_int(0, 1)) {
                        $attendance->approved_overtime_minutes = $attendance->overtime_minutes;
                    }
                }

                $attendance->save();
            }
        }

        // Rafiq signed in at the office yesterday but forgot to sign out.
        Attendance::query()->where('employee_id', $employees['employee@demo.test']->id)
            ->whereDate('work_date', $this->workday(now()->subDays(3), -1)->toDateString())
            ->whereNotNull('sign_in_at')->update(['sign_out_at' => null, 'sign_out_method' => null, 'worked_minutes' => 0, 'status' => AttendanceStatus::Incomplete]);
    }

    /**
     * Last month: calculated by Accounts, approved by Super Admin, mostly paid, payslips published.
     * Two months ago: fully paid and closed.
     *
     * @param  Collection<string, Employee>  $employees
     */
    private function payroll(Collection $employees): void
    {
        $service = app(PayrollService::class);
        $payments = app(SalaryPaymentService::class);
        $accounts = $employees['accounts@demo.test']->user;

        app(SalaryAdvanceService::class)->create($employees['imran@demo.test'], Money::toMinor('12000'), 4, $this->admin, 'advance', null, 'Medical emergency advance', now()->subMonthsNoOverflow(2)->format('Y-m'));

        foreach ([2, 1] as $monthsAgo) {
            $month = CarbonImmutable::now()->subMonthsNoOverflow($monthsAgo);

            if (PayrollPeriod::query()->where(['year' => $month->year, 'month' => $month->month])->exists()) {
                continue;
            }

            $period = $service->createPeriod($month->year, $month->month, $accounts);
            $service->generate($period, $accounts);
            $service->submitForReview($period, $accounts);
            $service->approve($period, $this->admin);

            foreach ($period->payrolls()->with('employee')->get() as $index => $payroll) {
                if ($monthsAgo === 1 && $index % 5 === 4) {
                    continue; // leave a few unpaid for the unpaid-salary report
                }

                $amount = ($monthsAgo === 1 && $index % 5 === 3) ? intdiv($payroll->net_salary, 2) : $payroll->net_salary;

                if ($amount > 0) {
                    $payments->record($payroll, [
                        'amount' => $amount, 'paid_on' => $month->endOfMonth()->toDateString(), 'method' => 'bank_transfer',
                        'transaction_reference' => 'DBBL-'.$month->format('Ym').'-'.str_pad((string) $payroll->id, 4, '0', STR_PAD_LEFT),
                    ], null, $this->admin);
                }
            }

            $service->publish($period->fresh(), $this->admin);

            if ($monthsAgo === 2) {
                $service->close($period->fresh(), $this->admin);
            }
        }
    }

    /**
     * Open items so every inbox has something to act on.
     *
     * @param  Collection<string, Employee>  $employees
     */
    private function pendingRequests(Collection $employees): void
    {
        if (Application::query()->whereIn('status', ['submitted', 'pending_approval', 'under_review'])->exists()) {
            return;
        }

        $leave = app(LeaveService::class);
        $workflow = app(ApplicationWorkflowService::class);
        $type = fn (string $code) => ApplicationType::query()->where('code', $code)->firstOrFail();
        $rafiq = $employees['employee@demo.test'];
        $sadia = $employees['sadia@demo.test'];
        $arif = $employees['arif@demo.test'];

        $start = $this->workday(now()->addDays(10));
        $leave->submit($rafiq, ['leave_type_id' => LeaveType::query()->where('code', 'AL')->value('id'), 'start_date' => $start->toDateString(), 'end_date' => $this->workday($start->addDay())->toDateString(), 'day_part' => 'full', 'reason' => 'Trip to Cox\'s Bazar'], null, $rafiq->user);

        $workflow->submit($sadia, $type('equipment'), ['subject' => 'Replacement laptop', 'description' => 'Current laptop battery no longer holds charge.'], ['item' => 'Laptop (16 GB RAM)'], [], $sadia->user);
        $workflow->submit($rafiq, $type('employment_certificate'), ['subject' => 'Certificate for bank loan', 'description' => 'Required by City Bank.'], ['purpose' => 'Bank'], [], $rafiq->user);
        $workflow->submit($arif, $type('remote_work'), ['subject' => 'Work from home', 'description' => 'Internet installation at home.'], ['start_date' => $this->workday(now()->addDays(3))->toDateString(), 'end_date' => $this->workday(now()->addDays(3))->toDateString()], [], $arif->user);
        $workflow->submit($employees['nadia@demo.test'], $type('salary_advance'), ['subject' => 'Salary advance', 'description' => 'House rent deposit.'], ['amount' => '20000', 'installments' => '4'], [], $employees['nadia@demo.test']->user);
        $workflow->submit($employees['shakil@demo.test'], $type('grievance'), ['subject' => 'Workplace concern', 'description' => 'Confidential matter for HR only.'], [], [], $employees['shakil@demo.test']->user);

        $returned = $workflow->submit($employees['mehedi@demo.test'], $type('general'), ['subject' => 'Training request', 'description' => 'ISTQB course.'], [], [], $employees['mehedi@demo.test']->user);
        $workflow->returnForRevision($returned, $employees['manager@demo.test']->user, 'Please add the course dates and cost.');
    }

    private function notices(): void
    {
        $items = [
            ['Welcome to the new HR portal', "Sign in and out from the office network using the attendance card on your dashboard.\nYou can apply for leave, submit requests and download payslips from anywhere.", NoticeType::General, NoticePriority::High],
            ['Victory Day holiday', 'The office will remain closed on 16 December for Victory Day.', NoticeType::Holiday, NoticePriority::Normal],
            ['Updated leave policy', 'Annual leave now requires 7 days of notice. Unused annual leave up to 10 days carries forward.', NoticeType::PolicyUpdate, NoticePriority::Normal],
            ['Monthly town hall', 'All-hands meeting this Thursday at 4:00 PM in the main conference room.', NoticeType::Meeting, NoticePriority::Normal],
        ];

        foreach ($items as [$title, $body, $type, $priority]) {
            Notice::query()->firstOrCreate(['title' => $title], [
                'body' => $body, 'type' => $type, 'priority' => $priority, 'status' => NoticeStatus::Published,
                'publish_at' => now()->subDays(random_int(0, 5)), 'target_all' => true, 'notified_at' => now(), 'created_by' => $this->admin->id,
            ]);
        }
    }

    /**
     * Move to the nearest working day (skipping Friday/Saturday) in the given direction.
     */
    private function workday(CarbonInterface $date, int $direction = 1): CarbonImmutable
    {
        $date = CarbonImmutable::instance($date);

        while (in_array($date->dayOfWeek, [5, 6], true)) {
            $date = $date->addDays($direction);
        }

        return $date;
    }
}
