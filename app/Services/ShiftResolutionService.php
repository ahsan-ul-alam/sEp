<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resolves which shift applies to an employee on a given work date and its concrete schedule.
 *
 * Priority: temporary employee assignment → employee assignment → department assignment → company default.
 */
class ShiftResolutionService
{
    /**
     * @var array<string, Shift|null>
     */
    private array $cache = [];

    public function __construct(private SettingsService $settings) {}

    public function resolve(Employee $employee, CarbonInterface $date): ?Shift
    {
        $day = $date->toDateString();
        $key = $employee->id.'|'.$day;

        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        $assignment = $this->activeAssignments($day)
            ->where('employee_id', $employee->id)
            ->orderByDesc('is_temporary')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if (! $assignment && $employee->department_id) {
            $assignment = $this->activeAssignments($day)
                ->where('department_id', $employee->department_id)
                ->whereNull('employee_id')
                ->orderByDesc('is_temporary')
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();
        }

        $shift = $assignment?->shift ?? $this->defaultShift();

        return $this->cache[$key] = $shift;
    }

    public function defaultShift(): ?Shift
    {
        return $this->cache['__default'] ??= Shift::query()->where('is_default', true)->where('is_active', true)->first();
    }

    /**
     * Concrete UTC start/end instants for a shift on a local work date. Overnight shifts end the next day.
     *
     * @param  Shift|array<string, mixed>  $shift  A shift or its stored snapshot.
     * @return array{start: CarbonImmutable, end: CarbonImmutable}
     */
    public function schedule(Shift|array $shift, CarbonInterface $workDate): array
    {
        $startTime = is_array($shift) ? $shift['start_time'] : $shift->start_time;
        $endTime = is_array($shift) ? $shift['end_time'] : $shift->end_time;
        $timezone = $this->settings->timezone();

        $start = CarbonImmutable::parse($workDate->toDateString().' '.$startTime, $timezone);
        $end = CarbonImmutable::parse($workDate->toDateString().' '.$endTime, $timezone);

        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
        }

        return ['start' => $start->utc(), 'end' => $end->utc()];
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /**
     * @return Builder<ShiftAssignment>
     */
    private function activeAssignments(string $day): Builder
    {
        return ShiftAssignment::query()
            ->with('shift')
            ->whereHas('shift', fn (Builder $q) => $q->where('is_active', true))
            ->whereDate('effective_from', '<=', $day)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day));
    }
}
