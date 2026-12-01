<?php

namespace App\Console\Commands;

use App\Services\AttendanceReconciliationService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('attendance:reconcile {--date= : Work date (Y-m-d); defaults to yesterday and today} {--days=1 : Additional past days to re-check}')]
#[Description('Create absence / holiday / leave rows for employees without attendance after the cutoff (idempotent).')]
class ReconcileAttendance extends Command
{
    public function handle(AttendanceReconciliationService $service, SettingsService $settings): int
    {
        $today = $settings->today();
        $dates = $this->option('date')
            ? [CarbonImmutable::parse($this->option('date'))]
            : collect(range((int) $this->option('days'), 0))->map(fn ($d) => $today->subDays($d))->all();

        foreach ($dates as $date) {
            $stats = $service->reconcileDate($date);
            $this->line(sprintf('%s: %d created, %d updated, %d awaiting cutoff', $date->toDateString(), $stats['created'], $stats['updated'], $stats['skipped']));
        }

        return self::SUCCESS;
    }
}
