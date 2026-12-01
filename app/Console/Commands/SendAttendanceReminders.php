<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\NotificationService;
use App\Services\SettingsService;
use App\Services\ShiftResolutionService;
use App\Services\WorkCalendarService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('attendance:send-reminders')]
#[Description('Remind employees who have not signed in some minutes after their shift starts (if enabled; once per day).')]
class SendAttendanceReminders extends Command
{
    public function handle(NotificationService $notifications, SettingsService $settings, ShiftResolutionService $shifts, WorkCalendarService $calendar): int
    {
        if (! $settings->get('attendance.reminder_enabled', false)) {
            $this->line('Reminders are disabled in settings.');

            return self::SUCCESS;
        }

        $today = $settings->today();
        $after = (int) $settings->get('attendance.reminder_after_minutes', 30);
        $sent = 0;

        Employee::query()->with('user')->where('status', 'active')->whereNotNull('user_id')
            ->whereDoesntHave('attendances', fn ($q) => $q->whereDate('work_date', $today->toDateString()))
            ->whereDoesntHave('leaveRequests', fn ($q) => $q->where('status', 'approved')->whereDate('start_date', '<=', $today->toDateString())->whereDate('end_date', '>=', $today->toDateString()))
            ->chunkById(200, function ($employees) use ($today, $after, $shifts, $calendar, $notifications, &$sent): void {
                foreach ($employees as $employee) {
                    $shift = $shifts->resolve($employee, $today);

                    if (! $shift || $calendar->nonWorkingStatus($employee, $today) !== null) {
                        continue;
                    }

                    $start = $shifts->schedule($shift, $today)['start'];

                    if (now()->lessThan($start->addMinutes($after)) || now()->greaterThan($start->addHours(4))) {
                        continue;
                    }

                    if (! Cache::add('attendance-reminder:'.$employee->id.':'.$today->toDateString(), true, now()->addDay())) {
                        continue;
                    }

                    $notifications->toEmployee($employee, 'attendance', __('Attendance reminder'), __('You have not signed in yet today.'), route('dashboard'));
                    $sent++;
                }
            });

        $this->info("{$sent} reminder(s) sent.");

        return self::SUCCESS;
    }
}
