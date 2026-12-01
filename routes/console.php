<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
|
| All tasks are idempotent and safe to run repeatedly. None auto-approves anything.
| Server cron (see README):  * * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1
|
*/

Schedule::command('attendance:reconcile')->hourly()->withoutOverlapping();
Schedule::command('attendance:flag-missing-sign-outs')->hourly()->withoutOverlapping();
Schedule::command('attendance:send-reminders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('attendance:prune-attempts')->dailyAt('02:30');
Schedule::command('leave:allocate')->dailyAt('00:15')->withoutOverlapping();
Schedule::command('holidays:notify-upcoming')->dailyAt('09:00');
Schedule::command('notices:process')->everyFiveMinutes()->withoutOverlapping();
