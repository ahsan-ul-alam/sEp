<?php

/*
|--------------------------------------------------------------------------
| HR / Attendance / Payroll configuration
|--------------------------------------------------------------------------
|
| "defaults" are the initial values of the database-backed company settings.
| Administrators change them from Settings in the UI; the database value wins.
| Nothing here is a legal or tax assumption: every rule is configurable.
|
*/

return [

    /*
    | Product name shown in the UI shell, browser tab and login screen.
    | The employer's own name/logo (Settings) appears on payslips and documents.
    */
    'brand' => env('APP_BRAND', 'Sellbees Portal'),

    'defaults' => [
        'company.name' => env('APP_NAME', 'Company'),
        'company.logo_path' => null,
        'company.address' => null,
        'company.phone' => null,
        'company.email' => null,
        'company.currency' => 'BDT',
        'company.timezone' => 'Asia/Dhaka',
        'company.date_format' => 'd-m-Y',
        'company.financial_year_start_month' => 7,

        'office.opening_time' => '09:00',
        'office.closing_time' => '18:00',
        'office.grace_minutes' => 15,
        'office.weekly_holidays' => [5, 6],

        'employee.id_prefix' => 'EMP-',
        'employee.id_padding' => 4,

        'attendance.early_sign_in_minutes' => 180,
        'attendance.sign_out_window_hours' => 8,
        'attendance.absence_cutoff_minutes' => 120,
        'attendance.mark_absent_below_half_day' => false,
        'attendance.deduct_break' => false,
        'attendance.leave_overrides_presence' => false,
        'attendance.reminder_enabled' => false,
        'attendance.reminder_after_minutes' => 30,
        'attendance.attempt_retention_days' => 180,

        'payroll.proration_method' => 'calendar_days',
        'payroll.deduction_base' => 'gross',
        'payroll.deduct_absence' => true,
        'payroll.half_day_as_half_absence' => true,
        'payroll.late_deduction_enabled' => false,
        'payroll.lates_per_day_deduction' => 3,
        'payroll.standard_daily_hours' => 8,
        'payroll.overtime_rate_percent' => 100,
        'payroll.allow_partial_payments' => true,
        'payroll.allow_self_approval' => false,
        'payroll.show_signature' => true,
        'payroll.signature_label' => 'Authorized Signature',

        'applications.tracking_prefix' => 'APP',
        'applications.allow_employee_cancel' => true,

        'leave.allow_backdated_requests' => true,
    ],

    /*
    | Upload limits (kilobytes) and allowed mime extensions for private documents.
    */
    'uploads' => [
        'max_kb' => (int) env('HR_UPLOAD_MAX_KB', 5120),
        'document_mimes' => 'pdf,jpg,jpeg,png,webp,doc,docx',
        'image_mimes' => 'jpg,jpeg,png,webp',
    ],

];
