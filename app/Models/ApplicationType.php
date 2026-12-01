<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\ApplicationHandler;
use Database\Factories\ApplicationTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'code', 'description', 'handler', 'requires_attachment', 'requires_manager_approval',
    'approver_role_id', 'final_approver_role_id', 'is_confidential', 'is_system', 'is_active',
])]
class ApplicationType extends Model
{
    /** @use HasFactory<ApplicationTypeFactory> */
    use Auditable, HasFactory;

    /**
     * Mirrors the database defaults so unsaved instances behave consistently.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'requires_attachment' => false,
        'requires_manager_approval' => false,
        'is_confidential' => false,
        'is_system' => false,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'handler' => ApplicationHandler::class,
            'requires_attachment' => 'boolean',
            'requires_manager_approval' => 'boolean',
            'is_confidential' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ApplicationTypeField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(ApplicationTypeField::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function approverRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'approver_role_id');
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function finalApproverRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'final_approver_role_id');
    }

    /**
     * Build the ordered approval steps used as an immutable snapshot on each application.
     *
     * @return array<int, array{type: string, role_id: int|null, label: string}>
     */
    public function approvalFlow(): array
    {
        $steps = [];

        if ($this->requires_manager_approval) {
            $steps[] = ['type' => 'department_manager', 'role_id' => null, 'label' => __('Department Manager')];
        }

        foreach ([$this->approverRole, $this->finalApproverRole] as $role) {
            if ($role) {
                $steps[] = ['type' => 'role', 'role_id' => $role->id, 'label' => $role->name];
            }
        }

        if ($steps === []) {
            $steps[] = ['type' => 'any_approver', 'role_id' => null, 'label' => __('Authorized Approver')];
        }

        return $steps;
    }

    /**
     * The permission an approver must hold for applications of this type.
     */
    public function approvalPermission(): string
    {
        return match ($this->handler) {
            ApplicationHandler::Leave => 'leave.approve',
            ApplicationHandler::AttendanceCorrection, ApplicationHandler::RemoteWork,
            ApplicationHandler::OutsideDuty, ApplicationHandler::Overtime => 'attendance.approve',
            default => 'applications.approve',
        };
    }
}
