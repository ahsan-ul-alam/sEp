<?php

namespace App\Console\Commands;

use App\Services\LeaveService;
use App\Services\SettingsService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('leave:allocate {--year= : Leave year (defaults to the current year)}')]
#[Description('Allocate yearly leave balances, carry forward and expire the previous year (idempotent).')]
class AllocateLeave extends Command
{
    public function handle(LeaveService $leave, SettingsService $settings): int
    {
        $year = (int) ($this->option('year') ?: $settings->today()->year);
        $stats = $leave->allocateYear($year);

        $this->info("{$year}: {$stats['allocated']} allocated, {$stats['carried']} carried forward, {$stats['expired']} expired.");

        return self::SUCCESS;
    }
}
