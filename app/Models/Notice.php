<?php

namespace App\Models;

use App\Enums\NoticePriority;
use App\Enums\NoticeStatus;
use App\Enums\NoticeType;
use Database\Factories\NoticeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'title', 'body', 'type', 'priority', 'status', 'publish_at', 'expires_at', 'attachment_path', 'attachment_name',
    'target_all', 'notified_at', 'created_by',
])]
class Notice extends Model
{
    /** @use HasFactory<NoticeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => NoticeType::class,
            'priority' => NoticePriority::class,
            'status' => NoticeStatus::class,
            'publish_at' => 'datetime',
            'expires_at' => 'datetime',
            'notified_at' => 'datetime',
            'target_all' => 'boolean',
        ];
    }

    /**
     * Published, currently active notices.
     *
     * @param  Builder<Notice>  $query
     */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->where('status', NoticeStatus::Published)
            ->where(fn (Builder $q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * Notices targeted at the given employee (all staff, their department, or them individually).
     *
     * @param  Builder<Notice>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?Employee $employee): void
    {
        $query->where(function (Builder $q) use ($employee): void {
            $q->where('target_all', true);

            if ($employee) {
                $q->orWhereHas('departments', fn (Builder $d) => $d->whereKey($employee->department_id))
                    ->orWhereHas('employees', fn (Builder $e) => $e->whereKey($employee->id));
            }
        });
    }

    /**
     * @return BelongsToMany<Department, $this>
     */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class);
    }

    /**
     * @return BelongsToMany<Employee, $this>
     */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
