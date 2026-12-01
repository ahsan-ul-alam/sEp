<?php

namespace App\Services;

use App\Enums\LeaveRequestStatus;
use App\Models\Application;
use App\Models\ApplicationType;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceException;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeSalaryComponent;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Notice;
use App\Models\Office;
use App\Models\OfficeNetwork;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Role;
use App\Models\SalaryAdvance;
use App\Models\SalaryAdvanceRecovery;
use App\Models\SalaryComponent;
use App\Models\SalaryPayment;
use App\Models\Shift;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Super Admin "delete anything" support: removes a record together with everything that
 * references it (or unlinks references where deleting them would be wrong, e.g. a department's
 * employees are kept and unassigned). Each call runs in one transaction and is audited.
 *
 * Only three guards remain, to keep the system usable: an admin cannot delete their own account,
 * the Super Admin role, or the last active Super Admin. The audit log itself is never deletable.
 */
class ForceDeleteService
{
    public function __construct(private AuditLogService $audit) {}

    public function delete(Model $model, User $actor): void
    {
        if (! $actor->isSuperAdmin()) {
            throw ValidationException::withMessages(['record' => __('Only a Super Admin can force-delete records.')]);
        }

        DB::transaction(function () use ($model, $actor): void {
            $label = class_basename($model).' #'.$model->getKey();
            $snapshot = collect($model->getAttributes())->except(['password', 'remember_token', 'bank_account_number', 'mobile_wallet_number'])->all();

            match (true) {
                $model instanceof Employee => $this->employee($model, $actor),
                $model instanceof User => $this->user($model, $actor),
                $model instanceof Department => $this->department($model),
                $model instanceof Designation => $this->designation($model),
                $model instanceof Office => $this->office($model),
                $model instanceof Shift => $this->shift($model),
                $model instanceof LeaveType => $this->leaveType($model),
                $model instanceof LeaveRequest => $this->leaveRequest($model),
                $model instanceof LeaveBalance => $model->delete(),
                $model instanceof Application => $this->application($model),
                $model instanceof ApplicationType => $this->applicationType($model),
                $model instanceof SalaryComponent => $this->salaryComponent($model),
                $model instanceof SalaryAdvance => $this->salaryAdvance($model),
                $model instanceof Payroll => $this->payroll($model),
                $model instanceof PayrollPeriod => $this->payrollPeriod($model),
                $model instanceof Attendance => $this->attendance($model),
                $model instanceof Role => $this->role($model),
                $model instanceof Notice => $this->notice($model),
                $model instanceof Holiday, $model instanceof OfficeNetwork, $model instanceof AttendanceException => $model->delete(),
                default => throw new InvalidArgumentException('Force delete is not supported for '.$model::class),
            };

            $this->audit->log('force_deleted', null, [$label => $snapshot], null);
        });
    }

    private function employee(Employee $employee, User $actor): void
    {
        if ($employee->user_id === $actor->id) {
            throw ValidationException::withMessages(['record' => __('You cannot delete your own employee record.')]);
        }

        $payrollIds = $employee->payrolls()->pluck('id');

        foreach (SalaryPayment::query()->whereIn('payroll_id', $payrollIds)->get() as $payment) {
            $this->deleteFile($payment->document_path);
            $payment->delete();
        }

        SalaryAdvanceRecovery::query()->whereIn('payroll_id', $payrollIds)
            ->orWhereIn('salary_advance_id', $employee->salaryAdvances()->pluck('id'))->delete();
        Payroll::query()->whereIn('id', $payrollIds)->delete();
        $employee->salaryAdvances()->delete();
        $employee->salaryStructures()->get()->each->delete();

        AttendanceCorrection::query()->where('employee_id', $employee->id)->delete();
        $employee->attendances()->delete();

        foreach ($employee->leaveRequests()->get() as $request) {
            $this->deleteFile($request->attachment_path);
            $request->delete();
        }

        $employee->applications()->get()->each(fn (Application $a) => $this->application($a));

        foreach ($employee->documents()->get() as $document) {
            $this->deleteFile($document->path);
        }

        $this->deleteFile($employee->photo_path);
        $user = $employee->user;
        $employee->delete();

        if ($user && $user->id !== $actor->id) {
            $this->user($user, $actor);
        }
    }

    private function user(User $user, User $actor): void
    {
        if ($user->id === $actor->id) {
            throw ValidationException::withMessages(['record' => __('You cannot delete your own account.')]);
        }

        if ($user->isSuperAdmin()) {
            $remaining = User::query()->where('is_active', true)->whereKeyNot($user->id)
                ->whereHas('roles', fn ($q) => $q->where('slug', Permissions::SUPER_ADMIN))->exists();

            if (! $remaining) {
                throw ValidationException::withMessages(['record' => __('The last active Super Admin cannot be deleted.')]);
            }
        }

        $user->notifications()->delete();
        app(UserAccountService::class)->invalidateSessions($user);
        $user->delete();
    }

    private function department(Department $department): void
    {
        $department->employees()->update(['department_id' => null]);
        $department->delete();
    }

    private function designation(Designation $designation): void
    {
        $designation->employees()->update(['designation_id' => null]);
        $designation->delete();
    }

    private function office(Office $office): void
    {
        $office->employees()->update(['office_id' => null]);
        $office->networks()->delete();
        $office->delete();
    }

    private function shift(Shift $shift): void
    {
        $shift->assignments()->delete();
        $shift->delete();
    }

    private function leaveType(LeaveType $type): void
    {
        LeaveRequest::query()->where('leave_type_id', $type->id)->get()->each(function (LeaveRequest $request): void {
            $this->deleteFile($request->attachment_path);
            $application = $request->application;
            $request->delete();

            if ($application) {
                $this->application($application);
            }
        });

        LeaveBalance::query()->where('leave_type_id', $type->id)->delete();
        $type->delete();
    }

    private function leaveRequest(LeaveRequest $request): void
    {
        if ($request->status === LeaveRequestStatus::Approved) {
            $balance = LeaveBalance::query()->where([
                'employee_id' => $request->employee_id, 'leave_type_id' => $request->leave_type_id, 'year' => $request->start_date->year,
            ])->first();
            $balance?->update(['used' => max(0, (float) $balance->used - (float) $request->days)]);
        }

        $this->deleteFile($request->attachment_path);
        $application = $request->application;
        $request->delete();

        if ($application) {
            $this->application($application);
        }
    }

    private function application(Application $application): void
    {
        foreach ($application->attachments()->get() as $attachment) {
            $this->deleteFile($attachment->path);
        }

        $application->delete();
    }

    private function applicationType(ApplicationType $type): void
    {
        Application::query()->where('application_type_id', $type->id)->get()->each(fn (Application $a) => $this->application($a));
        $type->delete();
    }

    private function salaryComponent(SalaryComponent $component): void
    {
        EmployeeSalaryComponent::query()->where('salary_component_id', $component->id)->delete();
        $component->delete();
    }

    private function salaryAdvance(SalaryAdvance $advance): void
    {
        $advance->recoveries()->delete();
        $advance->delete();
    }

    private function payroll(Payroll $payroll): void
    {
        foreach ($payroll->payments()->get() as $payment) {
            $this->deleteFile($payment->document_path);
            $payment->delete();
        }

        foreach (SalaryAdvanceRecovery::query()->where('payroll_id', $payroll->id)->get() as $recovery) {
            $advance = SalaryAdvance::query()->find($recovery->salary_advance_id);
            $advance?->update(['recovered_amount' => max(0, $advance->recovered_amount - $recovery->amount), 'status' => SalaryAdvance::STATUS_ACTIVE]);
            $recovery->delete();
        }

        $payroll->delete();
    }

    private function payrollPeriod(PayrollPeriod $period): void
    {
        $period->payrolls()->get()->each(fn (Payroll $p) => $this->payroll($p));
        $period->delete();
    }

    private function attendance(Attendance $attendance): void
    {
        AttendanceCorrection::query()->where('attendance_id', $attendance->id)->update(['attendance_id' => null]);
        $attendance->delete();
    }

    private function role(Role $role): void
    {
        if ($role->slug === Permissions::SUPER_ADMIN) {
            throw ValidationException::withMessages(['record' => __('The Super Admin role cannot be deleted.')]);
        }

        $role->delete();
    }

    private function notice(Notice $notice): void
    {
        $this->deleteFile($notice->attachment_path);
        $notice->delete();
    }

    private function deleteFile(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }
}
