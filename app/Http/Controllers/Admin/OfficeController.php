<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Office;
use App\Models\OfficeNetwork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OfficeController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('offices.manage') || $request->user()->can('office_networks.manage'), 403);

        return view('admin.offices.index', [
            'offices' => Office::query()->withCount(['employees', 'networks', 'networks as active_networks_count' => fn ($q) => $q->where('is_active', true)])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $office = Office::query()->create($this->validated($request));

        return $this->respond($request, __('Office created. Configure its authorized networks to enable attendance.'), route('offices.show', $office));
    }

    public function show(Request $request, Office $office): View
    {
        abort_unless($request->user()->can('offices.manage') || $request->user()->can('office_networks.manage'), 403);

        $office->load(['networks.creator', 'networks.updater']);

        return view('admin.offices.show', [
            'office' => $office,
            'history' => AuditLog::query()
                ->with('user')
                ->where('auditable_type', (new OfficeNetwork)->getMorphClass())
                ->whereIn('auditable_id', $office->networks->pluck('id')->merge(
                    AuditLog::query()->where('auditable_type', (new OfficeNetwork)->getMorphClass())
                        ->where('action', 'OfficeNetwork.deleted')->get()
                        ->filter(fn (AuditLog $log) => ($log->old_values['office_id'] ?? null) === $office->id)
                        ->pluck('auditable_id'),
                ))
                ->latest('id')
                ->limit(30)
                ->get(),
            'detectedIp' => $request->ip(),
        ]);
    }

    public function update(Request $request, Office $office): JsonResponse|RedirectResponse
    {
        $office->update($this->validated($request, $office));

        return $this->respond($request, __('Office updated.'), route('offices.show', $office));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Office $office = null): array
    {
        return ['is_active' => $request->boolean('is_active', true)] + $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('offices', 'code')->ignore($office?->id)],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
