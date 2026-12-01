<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Services\SettingsService;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /**
     * Validation rules and casts for every editable setting.
     *
     * @return array<string, array{rules: array<int, mixed>, cast: string}>
     */
    private function schema(): array
    {
        return [
            'company.name' => ['rules' => ['required', 'string', 'max:255'], 'cast' => 'string'],
            'company.address' => ['rules' => ['nullable', 'string', 'max:1000'], 'cast' => 'string'],
            'company.phone' => ['rules' => ['nullable', 'string', 'max:40'], 'cast' => 'string'],
            'company.email' => ['rules' => ['nullable', 'email', 'max:255'], 'cast' => 'string'],
            'company.currency' => ['rules' => ['required', 'string', 'max:10'], 'cast' => 'string'],
            'company.timezone' => ['rules' => ['required', Rule::in(DateTimeZone::listIdentifiers())], 'cast' => 'string'],
            'company.date_format' => ['rules' => ['required', Rule::in(['d-m-Y', 'd/m/Y', 'Y-m-d', 'm/d/Y', 'd M Y'])], 'cast' => 'string'],
            'company.financial_year_start_month' => ['rules' => ['required', 'integer', 'between:1,12'], 'cast' => 'int'],
            'office.opening_time' => ['rules' => ['required', 'date_format:H:i'], 'cast' => 'string'],
            'office.closing_time' => ['rules' => ['required', 'date_format:H:i'], 'cast' => 'string'],
            'office.grace_minutes' => ['rules' => ['required', 'integer', 'between:0,240'], 'cast' => 'int'],
            'office.weekly_holidays' => ['rules' => ['nullable', 'array'], 'cast' => 'int_array'],
            'employee.id_prefix' => ['rules' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-_\/]*$/'], 'cast' => 'string'],
            'employee.id_padding' => ['rules' => ['required', 'integer', 'between:1,10'], 'cast' => 'int'],
            'attendance.early_sign_in_minutes' => ['rules' => ['required', 'integer', 'between:0,720'], 'cast' => 'int'],
            'attendance.sign_out_window_hours' => ['rules' => ['required', 'integer', 'between:1,24'], 'cast' => 'int'],
            'attendance.absence_cutoff_minutes' => ['rules' => ['required', 'integer', 'between:0,1440'], 'cast' => 'int'],
            'attendance.mark_absent_below_half_day' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'attendance.deduct_break' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'attendance.leave_overrides_presence' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'attendance.reminder_enabled' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'attendance.reminder_after_minutes' => ['rules' => ['required', 'integer', 'between:5,480'], 'cast' => 'int'],
            'attendance.attempt_retention_days' => ['rules' => ['required', 'integer', 'between:7,3650'], 'cast' => 'int'],
            'payroll.proration_method' => ['rules' => ['required', Rule::in(['calendar_days', 'working_days', 'fixed_30'])], 'cast' => 'string'],
            'payroll.deduction_base' => ['rules' => ['required', Rule::in(['gross', 'basic'])], 'cast' => 'string'],
            'payroll.deduct_absence' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'payroll.half_day_as_half_absence' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'payroll.late_deduction_enabled' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'payroll.lates_per_day_deduction' => ['rules' => ['required', 'integer', 'between:1,31'], 'cast' => 'int'],
            'payroll.standard_daily_hours' => ['rules' => ['required', 'integer', 'between:1,24'], 'cast' => 'int'],
            'payroll.overtime_rate_percent' => ['rules' => ['required', 'integer', 'between:0,500'], 'cast' => 'int'],
            'payroll.allow_partial_payments' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'payroll.allow_self_approval' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'payroll.show_signature' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'payroll.signature_label' => ['rules' => ['required', 'string', 'max:100'], 'cast' => 'string'],
            'applications.tracking_prefix' => ['rules' => ['required', 'string', 'max:10', 'alpha_dash'], 'cast' => 'string'],
            'applications.allow_employee_cancel' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
            'leave.allow_backdated_requests' => ['rules' => ['nullable', 'boolean'], 'cast' => 'bool'],
        ];
    }

    public function edit(SettingsService $settings): View
    {
        return view('admin.settings.edit', [
            'settings' => $settings->all(),
            'timezones' => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()),
        ]);
    }

    public function update(Request $request, SettingsService $settings, AuditLogService $audit): JsonResponse|RedirectResponse
    {
        $schema = $this->schema();
        $rules = ['logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024']];

        foreach ($schema as $key => $definition) {
            $rules['settings.'.str_replace('.', '__', $key)] = $definition['rules'];
        }

        $rules['settings.office__weekly_holidays.*'] = ['integer', 'between:0,6'];
        $input = $request->validate($rules)['settings'] ?? [];
        $values = [];

        foreach ($schema as $key => $definition) {
            $raw = $input[str_replace('.', '__', $key)] ?? null;

            $values[$key] = match ($definition['cast']) {
                'int' => (int) $raw,
                'bool' => (bool) $raw,
                'int_array' => array_values(array_map('intval', (array) ($raw ?? []))),
                default => $raw === null ? null : (string) $raw,
            };
        }

        if ($request->hasFile('logo')) {
            $old = $settings->get('company.logo_path');

            if ($old) {
                Storage::disk('public')->delete($old);
            }

            $values['company.logo_path'] = $request->file('logo')->store('branding', 'public');
        }

        $changes = $settings->set($values);

        if ($changes['new'] !== []) {
            $audit->log('settings.updated', null, $changes['old'], $changes['new']);
        }

        return $this->respond($request, __('Settings saved.'), route('settings.edit'));
    }
}
