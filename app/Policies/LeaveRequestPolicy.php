<?php

namespace App\Policies;

use App\Models\LeaveRequest;
use App\Models\User;

class LeaveRequestPolicy
{
    public function view(User $user, LeaveRequest $leaveRequest): bool
    {
        $leaveRequest->loadMissing('employee');

        return $leaveRequest->employee->user_id === $user->id || $this->manage($user, $leaveRequest);
    }

    public function own(User $user, LeaveRequest $leaveRequest): bool
    {
        $leaveRequest->loadMissing('employee');

        return $leaveRequest->employee->user_id === $user->id;
    }

    public function manage(User $user, LeaveRequest $leaveRequest): bool
    {
        $leaveRequest->loadMissing('employee');

        return ($user->hasPermission('leave.manage') || $user->hasPermission('leave.approve'))
            && $user->canAccessEmployee($leaveRequest->employee)
            && $leaveRequest->employee->user_id !== $user->id;
    }
}
