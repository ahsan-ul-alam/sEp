<?php

namespace App\Models;

use App\Enums\ComponentType;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable([
    'payroll_period_id', 'employee_id', 'employee_salary_structure_id', 'payslip_number', 'snapshot', 'working_days',
    'payable_days', 'present_days', 'absent_days', 'paid_leave_days', 'unpaid_leave_days', 'holiday_days', 'late_count',
    'approved_overtime_minutes', 'gross_salary', 'total_deductions', 'net_salary', 'paid_amount', 'payment_status', 'published_at',
])]
class Payroll extends Model
{
    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'working_days' => 'decimal:1',
            'payable_days' => 'decimal:1',
            'present_days' => 'decimal:1',
            'absent_days' => 'decimal:1',
            'paid_leave_days' => 'decimal:1',
            'unpaid_leave_days' => 'decimal:1',
            'holiday_days' => 'decimal:1',
            'late_count' => 'integer',
            'approved_overtime_minutes' => 'integer',
            'gross_salary' => 'integer',
            'total_deductions' => 'integer',
            'net_salary' => 'integer',
            'paid_amount' => 'integer',
            'payment_status' => PaymentStatus::class,
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PayrollPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<PayrollItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<SalaryPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalaryPayment::class)->orderBy('paid_on');
    }

    /**
     * @return Collection<int, PayrollItem>
     */
    public function earnings(): Collection
    {
        return $this->items->where('type', ComponentType::Earning)->values();
    }

    /**
     * @return Collection<int, PayrollItem>
     */
    public function deductions(): Collection
    {
        return $this->items->where('type', ComponentType::Deduction)->values();
    }

    public function outstanding(): int
    {
        return max(0, $this->net_salary - $this->paid_amount);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }
}
