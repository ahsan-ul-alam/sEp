<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\ApprovalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'tracking_number', 'application_type_id', 'employee_id', 'subject', 'description', 'status', 'approval_flow',
    'current_step', 'cycle', 'is_confidential', 'submitted_at', 'decided_at', 'executed_at', 'executed_by',
])]
class Application extends Model
{
    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'approval_flow' => 'array',
            'current_step' => 'integer',
            'cycle' => 'integer',
            'is_confidential' => 'boolean',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }

    /**
     * Applications the user may see in the management inbox.
     *
     * @param  Builder<Application>  $query
     */
    #[Scope]
    protected function visibleToReviewer(Builder $query, User $user): void
    {
        $query->whereHas('employee', fn (Builder $q) => $q->accessibleBy($user));

        if (! $user->hasPermission('applications.view_confidential')) {
            $query->where('is_confidential', false);
        }
    }

    /**
     * @return BelongsTo<ApplicationType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ApplicationType::class, 'application_type_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<ApplicationFieldValue, $this>
     */
    public function fieldValues(): HasMany
    {
        return $this->hasMany(ApplicationFieldValue::class);
    }

    /**
     * @return HasMany<ApplicationApproval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(ApplicationApproval::class)->orderBy('cycle')->orderBy('step');
    }

    /**
     * @return HasMany<ApplicationComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(ApplicationComment::class)->latest();
    }

    /**
     * @return HasMany<ApplicationAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(ApplicationAttachment::class);
    }

    /**
     * @return HasMany<ApplicationStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(ApplicationStatusHistory::class)->orderBy('id');
    }

    /**
     * @return HasOne<LeaveRequest, $this>
     */
    public function leaveRequest(): HasOne
    {
        return $this->hasOne(LeaveRequest::class);
    }

    /**
     * @return HasOne<AttendanceCorrection, $this>
     */
    public function attendanceCorrection(): HasOne
    {
        return $this->hasOne(AttendanceCorrection::class);
    }

    /**
     * The approval row awaiting action for the current cycle, if any.
     */
    public function pendingApproval(): ?ApplicationApproval
    {
        return $this->approvals
            ->where('cycle', $this->cycle)
            ->where('status', ApprovalStatus::Pending)
            ->sortBy('step')
            ->first();
    }

    /**
     * Value of a structured field by key.
     */
    public function fieldValue(string $key): ?string
    {
        $this->loadMissing('fieldValues.field');

        return $this->fieldValues->first(fn (ApplicationFieldValue $value) => $value->field?->key === $key)?->value;
    }
}
