<?php

namespace App\Services;

use App\Enums\EmploymentChangeType;
use App\Enums\EmploymentStatus;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    /**
     * Attributes whose change is tracked as employment history.
     *
     * @var array<string, EmploymentChangeType>
     */
    private const TRACKED = [
        'department_id' => EmploymentChangeType::DepartmentTransfer,
        'designation_id' => EmploymentChangeType::DesignationChange,
        'office_id' => EmploymentChangeType::OfficeTransfer,
        'status' => EmploymentChangeType::StatusChange,
    ];

    public function __construct(
        private SettingsService $settings,
        private UserAccountService $accounts,
        private LeaveService $leave,
    ) {}

    /**
     * Generate the next employee ID using a locked sequence (safe under concurrency).
     */
    public function nextEmployeeCode(): string
    {
        return DB::transaction(function (): string {
            $row = Setting::query()->where('key', 'employee.id_sequence')->lockForUpdate()->first();

            if ($row === null) {
                $row = Setting::query()->create(['key' => 'employee.id_sequence', 'value' => 0]);
            }

            do {
                $next = ((int) $row->value) + 1;
                $row->update(['value' => $next]);
                $code = $this->settings->get('employee.id_prefix', 'EMP-').str_pad((string) $next, (int) $this->settings->get('employee.id_padding', 4), '0', STR_PAD_LEFT);
            } while (Employee::query()->where('employee_code', $code)->exists());

            return $code;
        });
    }

    /**
     * Create an employee and (optionally) a login account with a temporary password.
     *
     * @param  array<string, mixed>  $data
     * @return array{employee: Employee, temporary_password: string|null}
     */
    public function create(array $data, ?UploadedFile $photo, User $actor, bool $createAccount = true): array
    {
        $temporaryPassword = null;

        $employee = DB::transaction(function () use ($data, $photo, $actor, $createAccount, &$temporaryPassword): Employee {
            $userId = null;

            if ($createAccount) {
                if (User::query()->where('email', $data['email'])->exists()) {
                    throw ValidationException::withMessages(['email' => __('A user account with this email already exists.')]);
                }

                $temporaryPassword = $this->accounts->generateTemporaryPassword();
                $user = User::query()->create([
                    'name' => $data['full_name'],
                    'email' => $data['email'],
                    'password' => Hash::make($temporaryPassword),
                    'is_active' => true,
                    'must_change_password' => true,
                ]);
                $user->roles()->attach(Role::query()->where('slug', Permissions::EMPLOYEE)->value('id'));
                $userId = $user->id;
            }

            $employee = Employee::query()->create(array_merge($data, [
                'employee_code' => $this->nextEmployeeCode(),
                'user_id' => $userId,
                'status' => $data['status'] ?? EmploymentStatus::Active->value,
                'photo_path' => $photo?->store('employees/photos', 'local'),
            ]));

            $employee->histories()->create([
                'change_type' => EmploymentChangeType::Joined,
                'new_values' => $this->historySnapshot($employee),
                'effective_date' => $employee->joining_date,
                'remarks' => __('Employee record created'),
                'created_by' => $actor->id,
            ]);

            $this->leave->allocateYearFor($employee, $this->settings->today()->year);

            return $employee;
        });

        return ['employee' => $employee, 'temporary_password' => $temporaryPassword];
    }

    /**
     * Update an employee, recording history for organisational and status changes.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Employee $employee, array $data, ?UploadedFile $photo, User $actor, ?string $remarks = null, ?string $effectiveDate = null, ?int $applicationId = null, bool $isPromotion = false): Employee
    {
        return DB::transaction(function () use ($employee, $data, $photo, $actor, $remarks, $effectiveDate, $applicationId, $isPromotion): Employee {
            $before = $this->historySnapshot($employee);

            if ($photo) {
                if ($employee->photo_path) {
                    Storage::disk('local')->delete($employee->photo_path);
                }

                $data['photo_path'] = $photo->store('employees/photos', 'local');
            }

            $employee->fill($data);
            $dirty = array_intersect_key($employee->getDirty(), self::TRACKED);
            $statusChanged = $employee->isDirty('status');
            $employee->save();

            foreach (array_keys($dirty) as $attribute) {
                $type = ($isPromotion && $attribute === 'designation_id') ? EmploymentChangeType::Promotion : self::TRACKED[$attribute];

                $employee->histories()->create([
                    'change_type' => $type,
                    'old_values' => [$attribute => $before[$attribute] ?? null],
                    'new_values' => [$attribute => $this->historySnapshot($employee)[$attribute] ?? null],
                    'effective_date' => $effectiveDate ?? $this->settings->today()->toDateString(),
                    'remarks' => $remarks,
                    'application_id' => $applicationId,
                    'created_by' => $actor->id,
                ]);
            }

            if ($employee->user && ($employee->wasChanged('email') || $employee->wasChanged('full_name'))) {
                $employee->user->forceFill(['email' => $employee->email, 'name' => $employee->full_name])->save();
            }

            if ($statusChanged) {
                $this->syncAccountWithStatus($employee, $actor);
            }

            return $employee;
        });
    }

    /**
     * Permanently delete an employee only when no business history exists.
     */
    public function delete(Employee $employee): void
    {
        if ($employee->hasHistoricalRecords() || $employee->salaryStructures()->exists()) {
            throw ValidationException::withMessages(['employee' => __('This employee has attendance, payroll, leave or application records and cannot be deleted. Change the employment status instead.')]);
        }

        DB::transaction(function () use ($employee): void {
            foreach ($employee->documents as $document) {
                Storage::disk('local')->delete($document->path);
            }

            if ($employee->photo_path) {
                Storage::disk('local')->delete($employee->photo_path);
            }

            $user = $employee->user;
            $employee->delete();
            $user?->delete();
        });
    }

    private function syncAccountWithStatus(Employee $employee, User $actor): void
    {
        $user = $employee->user;

        if ($user === null) {
            return;
        }

        $loginAllowed = in_array($employee->status, [EmploymentStatus::Active, EmploymentStatus::OnLeave, EmploymentStatus::Suspended], true);

        if (! $loginAllowed && $user->is_active && $user->id !== $actor->id) {
            $this->accounts->deactivate($user, $actor);
        } elseif ($loginAllowed && ! $user->is_active) {
            $this->accounts->activate($user);
        }

        if (in_array($employee->status, [EmploymentStatus::Resigned, EmploymentStatus::Terminated], true) && $employee->exit_date === null) {
            $employee->update(['exit_date' => $this->settings->today()->toDateString()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function historySnapshot(Employee $employee): array
    {
        $employee->loadMissing(['department', 'designation', 'office']);

        return [
            'department_id' => $employee->department?->name,
            'designation_id' => $employee->designation?->name,
            'office_id' => $employee->office?->name,
            'status' => $employee->status?->label(),
            'employment_type' => $employee->employment_type?->label(),
        ];
    }
}
