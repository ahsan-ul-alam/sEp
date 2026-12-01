<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\ApprovalStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationAttachment;
use App\Models\ApplicationType;
use App\Services\ApplicationWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends Controller
{
    public function __construct(private ApplicationWorkflowService $workflow) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('applications.view_all') || $user->can('applications.review') || $user->can('leave.approve') || $user->can('attendance.approve') || $user->can('applications.approve'), 403);

        $query = Application::query()
            ->with(['type', 'employee.department', 'approvals'])
            ->visibleToReviewer($user)
            ->whereHas('employee', fn ($q) => $q->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id)))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($s) => $s
                ->where('tracking_number', 'like', '%'.$request->string('search').'%')
                ->orWhere('subject', 'like', '%'.$request->string('search').'%')
                ->orWhereHas('employee', fn ($e) => $e->search($request->string('search')->toString()))))
            ->when($request->filled('type'), fn ($q) => $q->where('application_type_id', $request->integer('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')));

        if ($request->query('view', 'pending') === 'pending' && ! $request->filled('status')) {
            $query->whereIn('status', ApplicationStatus::open());
        }

        $applications = $query->latest('submitted_at')->paginate(15)->withQueryString();
        $actionable = $applications->getCollection()->filter(fn (Application $a) => $this->workflow->canAct($user, $a))->pluck('id')->all();

        $view = view('admin.applications.index', [
            'applications' => $applications,
            'actionable' => $actionable,
            'types' => ApplicationType::query()->orderBy('name')->pluck('name', 'id'),
        ]);

        return $request->hasHeader('X-Partial') ? $view->fragment('table') : $view;
    }

    public function show(Request $request, Application $application): View
    {
        Gate::authorize('review', $application);

        $application->load(['type.fields', 'employee.department', 'employee.designation', 'fieldValues.field', 'attachments', 'approvals.role', 'approvals.actor', 'comments.user', 'statusHistories.user', 'leaveRequest.leaveType', 'attendanceCorrection']);

        return view('admin.applications.show', [
            'application' => $application,
            'canAct' => $this->workflow->canAct($request->user(), $application),
            'canComplete' => $request->user()->can('complete', $application) && $application->status === ApplicationStatus::Approved,
            'approvers' => $this->workflow->approversFor($application),
        ]);
    }

    public function approve(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        Gate::authorize('act', $application);
        $data = $request->validate(['remarks' => ['nullable', 'string', 'max:2000']]);

        $application = $this->workflow->approve($application, $request->user(), $data['remarks'] ?? null);

        return $this->respond($request, $application->status === ApplicationStatus::Approved ? __('Application approved.') : __('Step approved; forwarded to the next approver.'), route('applications.show', $application));
    }

    public function reject(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        Gate::authorize('act', $application);
        $data = $request->validate(['remarks' => ['required', 'string', 'max:2000']]);

        $this->workflow->reject($application, $request->user(), $data['remarks']);

        return $this->respond($request, __('Application rejected.'), route('applications.show', $application));
    }

    public function returnForRevision(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        Gate::authorize('act', $application);
        $data = $request->validate(['remarks' => ['required', 'string', 'max:2000']]);

        $this->workflow->returnForRevision($application, $request->user(), $data['remarks']);

        return $this->respond($request, __('Application returned for revision.'), route('applications.show', $application));
    }

    public function review(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        Gate::authorize('review', $application);

        $this->workflow->markUnderReview($application, $request->user());

        return $this->respond($request, __('Marked as under review.'), route('applications.show', $application));
    }

    public function comment(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        Gate::authorize('review', $application);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $this->workflow->comment($application, $request->user(), $data['body']);

        return $this->respond($request, __('Comment added.'), route('applications.show', $application));
    }

    public function complete(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        Gate::authorize('complete', $application);
        $data = $request->validate(['remarks' => ['nullable', 'string', 'max:2000']]);

        if ($application->type->handler->requiresExecution()) {
            abort(422, __('Use the employee profile to execute this change; the application is completed automatically.'));
        }

        $this->workflow->complete($application, $request->user(), $data['remarks'] ?? null);

        return $this->respond($request, __('Application marked as completed.'), route('applications.show', $application));
    }

    public function attachment(Application $application, ApplicationAttachment $attachment): StreamedResponse
    {
        Gate::authorize('review', $application);
        abort_unless($attachment->application_id === $application->id && Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    /**
     * Number of applications awaiting the user's action (used by dashboards).
     */
    public static function pendingFor(\App\Models\User $user): int
    {
        return Application::query()
            ->with(['type', 'employee', 'approvals'])
            ->visibleToReviewer($user)
            ->whereIn('status', ApplicationStatus::open())
            ->whereHas('approvals', fn ($q) => $q->where('status', ApprovalStatus::Pending))
            ->limit(200)
            ->get()
            ->filter(fn (Application $a) => app(ApplicationWorkflowService::class)->canAct($user, $a))
            ->count();
    }
}
