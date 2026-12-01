<?php

namespace App\Models;

use App\Concerns\Auditable;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'start_time', 'end_time', 'grace_minutes', 'expected_minutes', 'break_minutes', 'min_work_minutes',
    'half_day_minutes', 'overtime_threshold_minutes', 'weekly_off_days', 'is_overnight', 'is_default', 'is_active',
])]
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use Auditable, HasFactory;

    public const DAY_NAMES = [0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];

    protected function casts(): array
    {
        return [
            'weekly_off_days' => 'array',
            'is_overnight' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'grace_minutes' => 'integer',
            'expected_minutes' => 'integer',
            'break_minutes' => 'integer',
            'min_work_minutes' => 'integer',
            'half_day_minutes' => 'integer',
            'overtime_threshold_minutes' => 'integer',
        ];
    }

    /**
     * @return HasMany<ShiftAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    public function isWeeklyOff(int $dayOfWeek): bool
    {
        return in_array($dayOfWeek, array_map('intval', $this->weekly_off_days ?? []), true);
    }

    /**
     * Immutable copy of the rules applied to an attendance record.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'grace_minutes' => $this->grace_minutes,
            'expected_minutes' => $this->expected_minutes,
            'break_minutes' => $this->break_minutes,
            'min_work_minutes' => $this->min_work_minutes,
            'half_day_minutes' => $this->half_day_minutes,
            'overtime_threshold_minutes' => $this->overtime_threshold_minutes,
            'weekly_off_days' => $this->weekly_off_days,
            'is_overnight' => $this->is_overnight,
        ];
    }

    public function weeklyOffLabel(): string
    {
        return collect($this->weekly_off_days ?? [])
            ->map(fn ($day) => __(self::DAY_NAMES[(int) $day] ?? ''))
            ->implode(', ') ?: '—';
    }
}
