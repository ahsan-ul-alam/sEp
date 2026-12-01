<?php

namespace App\Console\Commands;

use App\Models\AttendanceAttempt;
use App\Services\SettingsService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('attendance:prune-attempts')]
#[Description('Delete attendance attempt logs older than the configured retention period (privacy).')]
class PruneAttendanceAttempts extends Command
{
    public function handle(SettingsService $settings): int
    {
        $days = (int) $settings->get('attendance.attempt_retention_days', 180);
        $deleted = AttendanceAttempt::query()->where('created_at', '<', now()->subDays($days))->delete();

        $this->info("{$deleted} attempt log(s) older than {$days} days deleted.");

        return self::SUCCESS;
    }
}
