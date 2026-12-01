<?php

namespace App\Services;

use App\Enums\ApplicationHandler;
use App\Enums\ApplicationStatus;
use App\Enums\ApprovalStatus;
use App\Enums\CustomFieldType;
use App\Models\Application;
use App\Models\ApplicationApproval;
use App\Models\ApplicationAttachment;
use App\Models\ApplicationComment;
use App\Models\ApplicationType;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Centralised multi-step approval workflow shared by every application type
 * (generic requests, leave, attendance corrections, remote work, overtime, salary advance...).
 */
class ApplicationWorkflowService
{
    public function __construct(
        private NotificationService $notifications,
        private AuditLogService $audit,
    ) {}

    /**
     * Create and submit an application.
     *
     * @param  array{subject: string, description?: string|null}  $data
     * @param  array<string, mixed>  $fieldValues  Keyed by field key; files as UploadedFile.
     * @param  array<int, UploadedFile>  $attachments
     */
    public function submit(Employee $employee, ApplicationType $type, array $data, array $fieldValues = [], array $attachments = [], ?User $actor = null): Application
    {
        if (! $type->is_active) {
            throw ValidationException::withMessages(['application_type_id' => __('This application type is not active.')]);
        }

        if ($type->requires_attachment && $attachments === [] && ! collect($fieldValues)->contains(fn ($v) => $v instanceof UploadedFile)) {
            throw ValidationException::withMessages(['attachments' => __('A supporting attachment is required for this application type.')]);
        }

        $actor ??= $employee->user;

        $application = DB::transaction(function () use ($employee, $type, $data, $fieldValues, $attachments, $actor): Application {
            $type->loadMissing(['approverRole', 'finalApproverRole', 'fields']);

            $application = Application::query()->create([
                'tracking_number' => 'TMP-'.Str::uuid(),
                'application_type_id' => $type->id,
                'employee_id' => $employee->id,
                'subject' => $data['subject'],
                'description' => $data['description'] ?? null,
                'status' => ApplicationStatus::Submitted,
                'approval_flow' => $type->approvalFlow(),
                'current_step' => 0,
                'cycle' => 1,
                'is_confidential' => $type->is_confidential,
                'submitted_at' => now(),
            ]);

            $application->update([
                'tracking_number' => sprintf('%s-%s-%06d', setting('applications.tracking_prefix', 'APP'), now()->format('Y'), $application->id),
            ]);

            $this->storeFieldValues($application, $type, $fieldValues, $actor);
            $this->storeAttachments($application, $attachments, $actor);
            $this->createApprovalSteps($application);
            $this->recordStatus($application, null, ApplicationStatus::Submitted, 'submitted', $actor);

            return $application;
        });

        $this->notifyAfterSubmission($application);

        return $application;
    }

    /**
     * Resubmit an application that was returned for revision. Starts a new approval cycle.
     *
     * @param  array{subject?: string, description?: string|null}  $data
     * @param  array<string, mixed>  $fieldValues
     */
    public function resubmit(Application $application, User $actor, array $data = [], array $fieldValues = []): Application
    {
        DB::transaction(function () use ($application, $actor, $data, $fieldValues): void {
            $application = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if ($application->status !== ApplicationStatus::ReturnedForRevision) {
                throw ValidationException::withMessages(['status' => __('Only applications returned for revision can be resubmitted.')]);
            }

            $application->approvals()->where('cycle', $application->cycle)->where('status', ApprovalStatus::Pending)
                ->update(['status' => ApprovalStatus::Superseded]);

            $application->fill(array_filter([
                'subject' => $data['subject'] ?? null,
                'description' => $data['description'] ?? null,
            ], fn ($v) => $v !== null));
            $application->cycle++;
            $application->current_step = 0;
            $application->status = ApplicationStatus::Submitted;
            $application->submitted_at = now();
            $application->save();

            if ($fieldValues !== []) {
                $this->storeFieldValues($application, $application->type, $fieldValues, $actor);
            }

            $this->createApprovalSteps($application);
            $this->recordStatus($application, ApplicationStatus::ReturnedForRevision, ApplicationStatus::Submitted, 'resubmitted', $actor);
        });

        $application->refresh();
        $this->notifyAfterSubmission($application);

        return $application;
    }

    /**
     * Users eligible to act on the application's current pending step.
     *
     * @return Collection<int, User>
     */
    public function approversFor(Application $application): Collection
    {
        $application->loadMissing(['employee', 'type', 'approvals']);
        $approval = $application->pendingApproval();

        if ($approval === null) {
            return collect();
        }

        return $this->candidatesForStep($application, $approval)->values();
    }

    /**
     * Whether the user may approve/reject/return the application right now.
     */
    public function canAct(User $user, Application $application): bool
    {
        $application->loadMissing(['employee', 'type', 'approvals']);

        if (! $user->is_active || ! $application->status->isOpen()) {
            return false;
        }

        if ($application->employee->user_id === $user->id) {
            return false;
        }

        $approval = $application->pendingApproval();

        return $approval !== null && $this->userMatchesStep($user, $application, $approval);
    }

    public function approve(Application $application, User $actor, ?string $remarks = null): Application
    {
        DB::transaction(function () use ($application, $actor, $remarks): void {
            [$application, $approval] = $this->lockForAction($application, $actor);

            $approval->update([
                'status' => ApprovalStatus::Approved,
                'acted_by' => $actor->id,
                'acted_at' => now(),
                'remarks' => $remarks,
            ]);

            $application->load('approvals');
            $next = $application->pendingApproval();
            $from = $application->status;

            if ($next) {
                $application->update(['status' => ApplicationStatus::PendingApproval, 'current_step' => $next->step]);
                $this->recordStatus($application, $from, ApplicationStatus::PendingApproval, 'step_approved', $actor, $remarks);

                return;
            }

            $application->update(['status' => ApplicationStatus::Approved, 'decided_at' => now()]);
            $this->recordStatus($application, $from, ApplicationStatus::Approved, 'approved', $actor, $remarks);
            $this->runApprovalHandler($application, $actor);
            $this->audit->log('application.approved', $application, ['status' => $from->value], ['status' => ApplicationStatus::Approved->value]);
        });

        $application->refresh();

        if ($application->status === ApplicationStatus::Approved) {
            $this->notifications->toEmployee($application->employee, 'application', __('Application approved'),
                __(':type (:number) has been approved.', ['type' => $application->type->name, 'number' => $application->tracking_number]),
                route('my.applications.show', $application));
        } else {
            $this->notifyApprovers($application);
        }

        return $application;
    }

    public function reject(Application $application, User $actor, string $remarks): Application
    {
        $this->assertReason($remarks);

        DB::transaction(function () use ($application, $actor, $remarks): void {
            [$application, $approval] = $this->lockForAction($application, $actor);

            $approval->update(['status' => ApprovalStatus::Rejected, 'acted_by' => $actor->id, 'acted_at' => now(), 'remarks' => $remarks]);
            $from = $application->status;
            $application->update(['status' => ApplicationStatus::Rejected, 'decided_at' => now()]);
            $this->recordStatus($application, $from, ApplicationStatus::Rejected, 'rejected', $actor, $remarks);
            $this->runTerminationHandler($application, $actor, 'rejected');
            $this->audit->log('application.rejected', $application, ['status' => $from->value], ['status' => ApplicationStatus::Rejected->value, 'reason' => $remarks]);
        });

        $application->refresh();
        $this->notifications->toEmployee($application->employee, 'application', __('Application rejected'),
            __(':type (:number) was rejected: :reason', ['type' => $application->type->name, 'number' => $application->tracking_number, 'reason' => Str::limit($remarks, 120)]),
            route('my.applications.show', $application));

        return $application;
    }

    public function returnForRevision(Application $application, User $actor, string $remarks): Application
    {
        $this->assertReason($remarks);

        DB::transaction(function () use ($application, $actor, $remarks): void {
            [$application, $approval] = $this->lockForAction($application, $actor);

            $approval->update(['status' => ApprovalStatus::Returned, 'acted_by' => $actor->id, 'acted_at' => now(), 'remarks' => $remarks]);
            $from = $application->status;
            $application->update(['status' => ApplicationStatus::ReturnedForRevision]);
            $this->recordStatus($application, $from, ApplicationStatus::ReturnedForRevision, 'returned', $actor, $remarks);
        });

        $application->refresh();
        $this->notifications->toEmployee($application->employee, 'application', __('Application returned for revision'),
            __(':type (:number) needs changes: :reason', ['type' => $application->type->name, 'number' => $application->tracking_number, 'reason' => Str::limit($remarks, 120)]),
            route('my.applications.show', $application));

        return $application;
    }

    public function markUnderReview(Application $application, User $actor): Application
    {
        DB::transaction(function () use ($application, $actor): void {
            $application = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if ($application->status !== ApplicationStatus::Submitted) {
                throw ValidationException::withMessages(['status' => __('Only newly submitted applications can be marked under review.')]);
            }

            $application->update(['status' => ApplicationStatus::UnderReview]);
            $this->recordStatus($application, ApplicationStatus::Submitted, ApplicationStatus::UnderReview, 'under_review', $actor);
        });

        $application->refresh();
        $this->notifications->toEmployee($application->employee, 'application', __('Application under review'),
            __(':number is now under review.', ['number' => $application->tracking_number]), route('my.applications.show', $application));

        return $application;
    }

    /**
     * Withdraw an application by its owner while it is still open or returned.
     */
    public function cancel(Application $application, User $actor, ?string $remarks = null): Application
    {
        DB::transaction(function () use ($application, $actor, $remarks): void {
            $application = Application::query()->with('employee')->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if ($application->employee->user_id !== $actor->id) {
                throw ValidationException::withMessages(['status' => __('Only the applicant can cancel this application.')]);
            }

            if (! $application->status->isOpen() && $application->status !== ApplicationStatus::ReturnedForRevision && $application->status !== ApplicationStatus::Draft) {
                throw ValidationException::withMessages(['status' => __('This application can no longer be cancelled.')]);
            }

            $from = $application->status;
            $application->approvals()->where('status', ApprovalStatus::Pending)->update(['status' => ApprovalStatus::Superseded]);
            $application->update(['status' => ApplicationStatus::Cancelled, 'decided_at' => now()]);
            $this->recordStatus($application, $from, ApplicationStatus::Cancelled, 'cancelled', $actor, $remarks);
            $this->runTerminationHandler($application, $actor, 'cancelled');
        });

        return $application->refresh();
    }

    /**
     * Mark an approved application as completed (after fulfilment or authorised execution).
     */
    public function complete(Application $application, User $actor, ?string $remarks = null): Application
    {
        DB::transaction(function () use ($application, $actor, $remarks): void {
            $application = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if ($application->status !== ApplicationStatus::Approved) {
                throw ValidationException::withMessages(['status' => __('Only approved applications can be completed.')]);
            }

            $application->update(['status' => ApplicationStatus::Completed, 'executed_at' => now(), 'executed_by' => $actor->id]);
            $this->recordStatus($application, ApplicationStatus::Approved, ApplicationStatus::Completed, 'completed', $actor, $remarks);
            $this->audit->log('application.completed', $application, null, ['remarks' => $remarks]);
        });

        $application->refresh();
        $this->notifications->toEmployee($application->employee, 'application', __('Application completed'),
            __(':number has been completed.', ['number' => $application->tracking_number]), route('my.applications.show', $application));

        return $application;
    }

    public function comment(Application $application, User $actor, string $body): ApplicationComment
    {
        $comment = $application->comments()->create(['user_id' => $actor->id, 'body' => $body]);

        if ($application->employee->user_id !== $actor->id) {
            $this->notifications->toEmployee($application->employee, 'application', __('New comment on your application'),
                __(':number: :comment', ['number' => $application->tracking_number, 'comment' => Str::limit($body, 120)]),
                route('my.applications.show', $application));
        }

        return $comment;
    }

    /**
     * @return array{0: Application, 1: ApplicationApproval}
     */
    private function lockForAction(Application $application, User $actor): array
    {
        $application = Application::query()->with(['employee', 'type'])->whereKey($application->id)->lockForUpdate()->firstOrFail();
        $application->load('approvals');

        if ($application->employee->user_id === $actor->id) {
            throw ValidationException::withMessages(['status' => __('You cannot act on your own application.')]);
        }

        if (! $application->status->isOpen()) {
            throw ValidationException::withMessages(['status' => __('This application has already been processed.')]);
        }

        $approval = $application->pendingApproval();

        if ($approval === null || ! $this->userMatchesStep($actor, $application, $approval)) {
            throw ValidationException::withMessages(['status' => __('You are not authorized to act on the current approval step.')]);
        }

        return [$application, $approval];
    }

    private function userMatchesStep(User $user, Application $application, ApplicationApproval $approval): bool
    {
        if ($application->employee->user_id === $user->id) {
            return false;
        }

        if (! $user->hasPermission($application->type->approvalPermission())) {
            return false;
        }

        if ($application->is_confidential && ! $user->hasPermission('applications.view_confidential')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return match ($approval->approver_type) {
            'department_manager' => $application->employee->department_id !== null
                && in_array($application->employee->department_id, $user->managedDepartmentIds(), true),
            'role' => $user->roles->contains('id', $approval->role_id) && $user->canAccessEmployee($application->employee),
            default => $user->canAccessEmployee($application->employee),
        };
    }

    /**
     * @return Collection<int, User>
     */
    private function candidatesForStep(Application $application, ApplicationApproval $approval): Collection
    {
        $query = User::query()->with('roles.permissions')->where('is_active', true);

        if ($application->employee->user_id) {
            $query->whereKeyNot($application->employee->user_id);
        }

        match ($approval->approver_type) {
            'department_manager' => $query->whereHas('managedDepartments', fn ($q) => $q->whereKey($application->employee->department_id ?? 0)),
            'role' => $query->whereHas('roles', fn ($q) => $q->whereKey($approval->role_id)),
            default => null,
        };

        // The query already limits department-manager and role steps to their holders, so
        // super admins are only notified for steps they genuinely belong to.
        return $query->get()->filter(fn (User $user) => $this->userMatchesStep($user, $application, $approval));
    }

    private function createApprovalSteps(Application $application): void
    {
        $application->loadMissing('employee');
        $created = 0;

        foreach ($application->approval_flow as $index => $step) {
            $approval = $application->approvals()->create([
                'cycle' => $application->cycle,
                'step' => $index + 1,
                'approver_type' => $step['type'],
                'role_id' => $step['role_id'] ?? null,
                'status' => ApprovalStatus::Pending,
            ]);

            if ($step['type'] === 'department_manager' && $this->candidatesForStep($application, $approval)->isEmpty()) {
                $approval->update(['status' => ApprovalStatus::Skipped, 'remarks' => __('No department manager assigned; step skipped.')]);

                continue;
            }

            $created++;
        }

        if ($created === 0) {
            $application->approvals()->create([
                'cycle' => $application->cycle,
                'step' => count($application->approval_flow) + 1,
                'approver_type' => 'any_approver',
                'status' => ApprovalStatus::Pending,
            ]);
        }

        $application->unsetRelation('approvals');
        $application->load('approvals');
        $application->update(['current_step' => $application->pendingApproval()?->step ?? 0]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function storeFieldValues(Application $application, ApplicationType $type, array $values, ?User $actor): void
    {
        foreach ($type->fields as $field) {
            if (! array_key_exists($field->key, $values)) {
                continue;
            }

            $value = $values[$field->key];

            if ($field->type === CustomFieldType::File) {
                if (! $value instanceof UploadedFile) {
                    continue;
                }

                $attachment = $this->storeAttachment($application, $value, $actor, $field->id);
                $value = (string) $attachment->id;
            }

            $application->fieldValues()->updateOrCreate(
                ['application_type_field_id' => $field->id],
                ['value' => $value === null ? null : (string) $value],
            );
        }
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    private function storeAttachments(Application $application, array $files, ?User $actor): void
    {
        foreach ($files as $file) {
            $this->storeAttachment($application, $file, $actor);
        }
    }

    private function storeAttachment(Application $application, UploadedFile $file, ?User $actor, ?int $fieldId = null): ApplicationAttachment
    {
        return $application->attachments()->create([
            'application_type_field_id' => $fieldId,
            'path' => $file->store('applications/'.$application->id, 'local'),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime_type' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'uploaded_by' => $actor?->id,
        ]);
    }

    private function recordStatus(Application $application, ?ApplicationStatus $from, ApplicationStatus $to, string $event, ?User $actor, ?string $remarks = null): void
    {
        $application->statusHistories()->create([
            'from_status' => $from,
            'to_status' => $to,
            'event' => $event,
            'user_id' => $actor?->id,
            'remarks' => $remarks,
            'created_at' => now(),
        ]);
    }

    private function assertReason(string $remarks): void
    {
        if (trim($remarks) === '') {
            throw ValidationException::withMessages(['remarks' => __('A reason is required.')]);
        }
    }

    private function notifyAfterSubmission(Application $application): void
    {
        $application->loadMissing(['type', 'employee']);

        $this->notifications->toEmployee($application->employee, 'application', __('Application submitted'),
            __(':type has been submitted with tracking number :number.', ['type' => $application->type->name, 'number' => $application->tracking_number]),
            route('my.applications.show', $application));

        $this->notifyApprovers($application);
    }

    private function notifyApprovers(Application $application): void
    {
        $application->unsetRelation('approvals');
        $approvers = $this->approversFor($application);

        $this->notifications->send($approvers, 'approval', __('Approval requested'),
            __(':employee submitted :type (:number).', [
                'employee' => $application->employee->full_name,
                'type' => $application->type->name,
                'number' => $application->tracking_number,
            ]),
            route('applications.show', $application));
    }

    /**
     * Apply the business effect of a final approval inside the approval transaction.
     */
    private function runApprovalHandler(Application $application, User $actor): void
    {
        match ($application->type->handler) {
            ApplicationHandler::Leave => app(LeaveService::class)->applyApproval($application, $actor),
            ApplicationHandler::AttendanceCorrection => app(AttendanceCorrectionService::class)->applyApproval($application, $actor),
            ApplicationHandler::RemoteWork, ApplicationHandler::OutsideDuty => app(AttendanceExceptionService::class)->createFromApplication($application, $actor),
            ApplicationHandler::Overtime => app(AttendanceCorrectionService::class)->approveOvertime($application, $actor),
            ApplicationHandler::SalaryAdvance => app(SalaryAdvanceService::class)->createFromApplication($application, $actor),
            default => null,
        };
    }

    private function runTerminationHandler(Application $application, User $actor, string $outcome): void
    {
        match ($application->type->handler) {
            ApplicationHandler::Leave => app(LeaveService::class)->applyTermination($application, $outcome),
            ApplicationHandler::AttendanceCorrection => app(AttendanceCorrectionService::class)->applyTermination($application, $actor, $outcome),
            default => null,
        };
    }
}
