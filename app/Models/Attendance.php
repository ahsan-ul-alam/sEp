<?php

namespace App\Models;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'employee_id', 'work_date', 'shift_id', 'shift_snapshot', 'scheduled_start_at', 'scheduled_end_at',
    'sign_in_at', 'sign_out_at', 'sign_in_ip', 'sign_out_ip', 'sign_in_network_id', 'sign_out_network_id',
    'sign_in_method', 'sign_out_method', 'status', 'is_late', 'late_minutes', 'is_early_departure',
    'early_departure_minutes', 'worked_minutes', 'overtime_minutes', 'approved_overtime_minutes', 'is_corrected', 'remarks',
])]
class Attendance extends Model
{
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'shift_snapshot' => 'array',
            'scheduled_start_at' => 'datetime',
            'scheduled_end_at' => 'datetime',
            'sign_in_at' => 'datetime',
            'sign_out_at' => 'datetime',
            'sign_in_method' => AttendanceMethod::class,
            'sign_out_method' => AttendanceMethod::class,
            'status' => AttendanceStatus::class,
            'is_late' => 'boolean',
            'is_early_departure' => 'boolean',
            'is_corrected' => 'boolean',
            'late_minutes' => 'integer',
            'early_departure_minutes' => 'integer',
            'worked_minutes' => 'integer',
            'overtime_minutes' => 'integer',
            'approved_overtime_minutes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<OfficeNetwork, $this>
     */
    public function signInNetwork(): BelongsTo
    {
        return $this->belongsTo(OfficeNetwork::class, 'sign_in_network_id');
    }

    /**
     * @return HasMany<AttendanceCorrection, $this>
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class);
    }

    public function isOpen(): bool
    {
        return $this->sign_in_at !== null && $this->sign_out_at === null;
    }
}
