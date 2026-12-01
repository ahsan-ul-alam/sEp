<?php

namespace App\Services;

use App\Enums\NoticeStatus;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class NoticeService
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * Notify targeted employees once a notice is live. Idempotent via notified_at.
     */
    public function notifyIfLive(Notice $notice): int
    {
        $notice->refresh();

        if ($notice->notified_at || $notice->status !== NoticeStatus::Published
            || ($notice->publish_at && $notice->publish_at->isFuture())
            || ($notice->expires_at && $notice->expires_at->isPast())) {
            return 0;
        }

        $claimed = DB::table('notices')->where('id', $notice->id)->whereNull('notified_at')->update(['notified_at' => now()]);

        if ($claimed === 0) {
            return 0;
        }

        $users = User::query()
            ->where('is_active', true)
            ->whereHas('employee', fn ($q) => $q->employed()->when(! $notice->target_all, fn ($q) => $q->where(fn ($t) => $t
                ->whereIn('department_id', $notice->departments()->pluck('departments.id'))
                ->orWhereIn('id', $notice->employees()->pluck('employees.id')))))
            ->get();

        $this->notifications->send($users, 'notice', __('New announcement'), $notice->title, route('notices.feed.show', $notice));

        return $users->count();
    }

    /**
     * Mark published notices past their expiry as expired.
     */
    public function expire(): int
    {
        return Notice::query()
            ->where('status', NoticeStatus::Published)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => NoticeStatus::Expired]);
    }
}
