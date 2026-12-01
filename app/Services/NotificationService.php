<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

class NotificationService
{
    /**
     * Send an in-app notification to one or many users (inactive users are skipped).
     *
     * @param  User|Collection<int, User>|array<int, User>|null  $users
     */
    public function send(User|Collection|array|null $users, string $category, string $title, string $message, ?string $url = null): void
    {
        $recipients = collect($users instanceof User ? [$users] : ($users ?? []))
            ->filter(fn ($user) => $user instanceof User && $user->is_active)
            ->unique('id')
            ->values();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new SystemNotification($category, $title, $message, $url));
    }

    public function toEmployee(Employee $employee, string $category, string $title, string $message, ?string $url = null): void
    {
        $employee->loadMissing('user');

        $this->send($employee->user, $category, $title, $message, $url);
    }

    /**
     * Active users holding the given permission.
     *
     * @return Collection<int, User>
     */
    public function usersWithPermission(string $permission): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('slug', 'super-admin')
                ->orWhereHas('permissions', fn ($p) => $p->where('slug', $permission)))
            ->get();
    }
}
