<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HolidayType;
use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\Office;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HolidayController extends Controller
{
    public function index(Request $request): View
    {
        $year = (int) $request->integer('year', now()->year);

        return view('admin.holidays.index', [
            'year' => $year,
            'holidays' => Holiday::query()->with('office')->whereYear('start_date', $year)->orderBy('start_date')->get(),
            'offices' => Office::query()->orderBy('name')->pluck('name', 'id'),
            'types' => HolidayType::options(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Holiday::query()->create($this->validated($request));

        return $this->respond($request, __('Holiday added.'), route('holidays.index', ['year' => substr($request->input('start_date'), 0, 4)]));
    }

    public function update(Request $request, Holiday $holiday): JsonResponse|RedirectResponse
    {
        $holiday->update($this->validated($request));

        return $this->respond($request, __('Holiday updated.'));
    }

    public function destroy(Request $request, Holiday $holiday): JsonResponse|RedirectResponse
    {
        $holiday->delete();

        return $this->respond($request, __('Holiday removed.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'type' => ['required', Rule::enum(HolidayType::class)],
            'office_id' => ['nullable', 'integer', Rule::exists('offices', 'id')],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
