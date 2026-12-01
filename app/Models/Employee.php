<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\EmploymentStatus;
use App\Enums\EmploymentType;
use Carbon\CarbonInterface;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id', 'employee_code', 'full_name', 'photo_path', 'email', 'phone', 'date_of_birth', 'gender',
    'blood_group', 'present_address', 'permanent_address', 'emergency_contact_name', 'emergency_contact_phone',
    'emergency_contact_relation', 'department_id', 'designation_id', 'office_id', 'reporting_manager_id',
    'employment_type', 'joining_date', 'probation_months', 'confirmation_date', 'exit_date', 'status',
    'payment_method', 'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_number', 'mobile_wallet_number',
])]
#[Hidden(['bank_account_number', 'mobile_wallet_number'])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use Auditable, HasFactory;

    /**
     * @var array<int, string>
     */
    protected array $auditMask = ['bank_account_number', 'mobile_wallet_number'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'joining_date' => 'date',
            'confirmation_date' => 'date',
            'exit_date' => 'date',
            'employment_type' => EmploymentType::class,
            'status' => EmploymentStatus::class,
            'probation_months' => 'integer',
            'bank_account_number' => 'encrypted',
            'mobile_wallet_number' => 'encrypted',
        ];
    }

    /**
     * Restrict the query to employees the given user may access as a manager/administrator.
     *
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function accessibleBy(Builder $query, User $user): void
    {
        if ($user->hasAllDepartmentAccess()) {
            return;
        }

        $query->whereIn('department_id', $user->managedDepartmentIds() ?: [0]);
    }

    /**
     * Employees counted as currently employed (eligible for attendance reconciliation and payroll).
     *
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function employed(Builder $query): void
    {
        $query->whereIn('status', [EmploymentStatus::Active, EmploymentStatus::OnLeave, EmploymentStatus::Suspended]);
    }

    /**
     * Employees whose employment overlaps the given date range.
     *
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function employedBetween(Builder $query, CarbonInterface $start, CarbonInterface $end): void
    {
        $query->whereDate('joining_date', '<=', $end->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('exit_date')->orWhereDate('exit_date', '>=', $start->toDateString()));
    }

    /**
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        if ($term === null || trim($term) === '') {
            return;
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($term)).'%';

        $query->where(fn (Builder $q) => $q->where('full_name', 'like', $like)
            ->orWhere('employee_code', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('phone', 'like', $like));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Designation, $this>
     */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    /**
     * @return BelongsTo<Office, $this>
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reporting_manager_id');
    }

    /**
     * @return HasMany<EmployeeDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /**
     * @return HasMany<EmploymentHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(EmploymentHistory::class);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * @return HasMany<ShiftAssignment, $this>
     */
    public function shiftAssignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    /**
     * @return HasMany<LeaveBalance, $this>
     */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * @return HasMany<LeaveRequest, $this>
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * @return HasMany<EmployeeSalaryStructure, $this>
     */
    public function salaryStructures(): HasMany
    {
        return $this->hasMany(EmployeeSalaryStructure::class);
    }

    /**
     * @return HasOne<EmployeeSalaryStructure, $this>
     */
    public function currentSalaryStructure(): HasOne
    {
        return $this->hasOne(EmployeeSalaryStructure::class)->ofMany(
            ['effective_from' => 'max', 'id' => 'max'],
            fn (Builder $query) => $query->whereDate('effective_from', '<=', now()->toDateString()),
        );
    }

    /**
     * @return HasMany<Payroll, $this>
     */
    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }

    /**
     * @return HasMany<SalaryAdvance, $this>
     */
    public function salaryAdvances(): HasMany
    {
        return $this->hasMany(SalaryAdvance::class);
    }

    /**
     * Whether the employee has business records that forbid permanent deletion.
     */
    public function hasHistoricalRecords(): bool
    {
        return $this->attendances()->exists()
            || $this->payrolls()->exists()
            || $this->applications()->exists()
            || $this->leaveRequests()->exists();
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? route('employees.photo', $this) : null;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->full_name)) ?: [];

        return strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }

    /**
     * Masked bank account for display to users without full access.
     */
    public function maskedAccountNumber(): ?string
    {
        $number = $this->bank_account_number;

        if (! $number) {
            return null;
        }

        return str_repeat('•', max(0, mb_strlen($number) - 4)).mb_substr($number, -4);
    }
}
