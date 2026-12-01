<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function index(): View
    {
        return view('admin.shifts.index', [
            'shifts' => Shift::query()->withCount('assignments')->orderByDesc('is_default')->orderBy('name')->get(),
            'assignments' => ShiftAssignment::query()->with(['shift', 'department'])->whereNotNull('department_id')->whereNull('employee_id')
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()->toDateString()))
                ->orderByDesc('effective_from')->get(),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $data = $this->validated($request);

            if ($data['is_default']) {
                Shift::query()->where('is_default', true)->update(['is_default' => false]);
            }

            Shift::query()->create($data);
        });

        return $this->respond($request, __('Shift created.'), route('shifts.index'));
    }

    public function update(Request $request, Shift $shift): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($request, $shift): void {
            $data = $this->validated($request);

            if ($data['is_default']) {
                Shift::query()->whereKeyNot($shift->id)->where('is_default', true)->update(['is_default' => false]);
            }

            $shift->update($data);
        });

        return $this->respond($request, __('Shift updated. Existing attendance keeps the rules that applied at the time.'), route('shifts.index'));
    }

    /**
     * Department-level shift assignment.
     */
    public function assign(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'shift_id' => ['required', Rule::exists('shifts', 'id')->where('is_active', true)],
            'department_id' => ['required', Rule::exists('departments', 'id')],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        ShiftAssignment::query()->create($data + ['is_temporary' => $request->boolean('is_temporary'), 'created_by' => $request->user()->id]);

        return $this->respond($request, __('Shift assigned to department.'), route('shifts.index'));
    }

    public function assignEmployee(Request $request, Employee $employee): JsonResponse|RedirectResponse
    {
        Gate::authorize('view', $employee);
        abort_unless($request->user()->canAccessEmployee($employee), 403);

        $data = $request->validate([
            'shift_id' => ['required', Rule::exists('shifts', 'id')->where('is_active', true)],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $employee->shiftAssignments()->create($data + ['is_temporary' => $request->boolean('is_temporary'), 'created_by' => $request->user()->id]);

        return $this->respond($request, __('Shift assigned.'), route('employees.show', $employee));
    }

    /**
     * End an assignment (history is kept; assignments are never deleted).
     */
    public function endAssignment(Request $request, ShiftAssignment $assignment): JsonResponse|RedirectResponse
    {
        $end = now()->subDay()->toDateString();
        $assignment->update(['effective_to' => max($end, $assignment->effective_from->toDateString())]);

        return $this->respond($request, __('Assignment ended.'), route('shifts.index'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'expected_minutes' => ['required', 'integer', 'min:30', 'max:1440'],
            'break_minutes' => ['required', 'integer', 'min:0', 'max:480'],
            'min_work_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'half_day_minutes' => ['required', 'integer', 'min:0', 'max:1440', 'lte:min_work_minutes'],
            'overtime_threshold_minutes' => ['required', 'integer', 'min:0', 'max:600'],
            'weekly_off_days' => ['nullable', 'array'],
            'weekly_off_days.*' => ['integer', 'between:0,6'],
        ]);

        $data['weekly_off_days'] = array_values(array_map('intval', $data['weekly_off_days'] ?? []));
        $data['is_overnight'] = $request->boolean('is_overnight') || $data['end_time'] <= $data['start_time'];
        $data['is_default'] = $request->boolean('is_default');
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
