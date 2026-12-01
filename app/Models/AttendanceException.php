<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Explicitly approved remote-work or field-work exception allowing attendance off the office network.
 */
#[Fillable(['employee_id', 'type', 'start_date', 'end_date', 'reason', 'application_id', 'approved_by', 'revoked_at'])]
class AttendanceException extends Model
{
    use Auditable;

    public const TYPE_REMOTE = 'remote_work';

    public const TYPE_OUTSIDE_DUTY = 'outside_duty';

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'revoked_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
