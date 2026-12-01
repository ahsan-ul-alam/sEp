<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['application_id', 'cycle', 'step', 'approver_type', 'role_id', 'status', 'acted_by', 'acted_at', 'remarks'])]
class ApplicationApproval extends Model
{
    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'acted_at' => 'datetime',
            'cycle' => 'integer',
            'step' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }

    public function label(): string
    {
        return match ($this->approver_type) {
            'department_manager' => __('Department Manager'),
            'role' => $this->role?->name ?? __('Approver'),
            default => __('Authorized Approver'),
        };
    }
}
