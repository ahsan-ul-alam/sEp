<?php

namespace App\Models;

use App\Enums\CorrectionType;
use App\Enums\LeaveRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'employee_id', 'application_id', 'attendance_id', 'work_date', 'type', 'requested_sign_in_at',
    'requested_sign_out_at', 'reason', 'status', 'original_values', 'applied_values', 'decided_by', 'decided_at',
])]
class AttendanceCorrection extends Model
{
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'type' => CorrectionType::class,
            'status' => LeaveRequestStatus::class,
            'requested_sign_in_at' => 'datetime',
            'requested_sign_out_at' => 'datetime',
            'original_values' => 'array',
            'applied_values' => 'array',
            'decided_at' => 'datetime',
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
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
