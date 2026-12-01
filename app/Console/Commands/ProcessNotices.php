<?php

namespace App\Console\Commands;

use App\Enums\NoticeStatus;
use App\Models\Notice;
use App\Services\NoticeService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('notices:process')]
#[Description('Expire notices past their expiry date and notify employees about scheduled notices that went live.')]
class ProcessNotices extends Command
{
    public function handle(NoticeService $notices): int
    {
        $expired = $notices->expire();
        $notified = 0;

        Notice::query()->where('status', NoticeStatus::Published)->whereNull('notified_at')
            ->where(fn ($q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->each(function (Notice $notice) use ($notices, &$notified): void {
                $notified += $notices->notifyIfLive($notice);
            });

        $this->info("{$expired} notice(s) expired, {$notified} notification(s) sent.");

        return self::SUCCESS;
    }
}
