<?php

namespace App\Console\Commands;

use App\Services\AttendanceReconciliationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('attendance:flag-missing-sign-outs')]
#[Description('Mark sessions whose sign-out window has closed as Incomplete. Never invents a sign-out time.')]
class FlagMissingSignOuts extends Command
{
    public function handle(AttendanceReconciliationService $service): int
    {
        $this->info($service->flagMissingSignOuts().' attendance record(s) flagged as incomplete.');

        return self::SUCCESS;
    }
}
