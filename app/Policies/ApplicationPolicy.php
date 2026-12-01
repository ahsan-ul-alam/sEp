<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;
use App\Services\ApplicationWorkflowService;

class ApplicationPolicy
{
    public function __construct(private ApplicationWorkflowService $workflow) {}

    /**
     * The applicant themself.
     */
    public function own(User $user, Application $application): bool
    {
        $application->loadMissing('employee');

        return $application->employee->user_id === $user->id;
    }

    /**
     * Management-side visibility (department scoped, confidential types restricted).
     */
    public function review(User $user, Application $application): bool
    {
        $application->loadMissing(['employee', 'type']);

        if ($application->employee->user_id === $user->id) {
            return false;
        }

        if ($application->is_confidential && ! $user->hasPermission('applications.view_confidential')) {
            return false;
        }

        $canSee = $user->hasPermission('applications.view_all')
            || $user->hasPermission('applications.review')
            || $user->hasPermission($application->type->approvalPermission());

        return ($canSee && $user->canAccessEmployee($application->employee)) || $this->workflow->canAct($user, $application);
    }

    public function act(User $user, Application $application): bool
    {
        return $this->workflow->canAct($user, $application);
    }

    public function complete(User $user, Application $application): bool
    {
        $application->loadMissing(['employee', 'type']);

        if ($application->employee->user_id === $user->id) {
            return false;
        }

        $permission = $application->type->handler->requiresExecution() ? 'applications.execute' : 'applications.review';

        return $user->hasPermission($permission) && $user->canAccessEmployee($application->employee);
    }
}
