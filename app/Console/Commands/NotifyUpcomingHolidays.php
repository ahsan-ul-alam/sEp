<?php

namespace App\Console\Commands;

use App\Models\Holiday;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\SettingsService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('holidays:notify-upcoming {--days=3 : Notify about holidays starting within this many days}')]
#[Description('Notify employees about upcoming holidays (each holiday notified once).')]
class NotifyUpcomingHolidays extends Command
{
    public function handle(NotificationService $notifications, SettingsService $settings): int
    {
        $today = $settings->today();
        $holidays = Holiday::query()
            ->whereDate('start_date', '>', $today->toDateString())
            ->whereDate('start_date', '<=', $today->addDays((int) $this->option('days'))->toDateString())
            ->get();

        foreach ($holidays as $holiday) {
            if (! Cache::add('holiday-notified:'.$holiday->id.':'.$holiday->start_date->toDateString(), true, now()->addDays(60))) {
                continue;
            }

            $users = User::query()->where('is_active', true)
                ->whereHas('employee', fn ($q) => $q->employed()->when($holiday->office_id, fn ($o) => $o->where('office_id', $holiday->office_id)))
                ->get();

            $notifications->send($users, 'holiday', __('Upcoming holiday'),
                __(':name on :date', ['name' => $holiday->name, 'date' => format_date($holiday->start_date)]), null);

            $this->line("Notified {$users->count()} users about {$holiday->name}.");
        }

        return self::SUCCESS;
    }
}
