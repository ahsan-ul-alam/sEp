<?php

namespace App\Http\Controllers\Self;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationAttachment;
use App\Models\ApplicationType;
use App\Models\ApplicationTypeField;
use App\Services\ApplicationWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends Controller
{
    public function __construct(private ApplicationWorkflowService $workflow) {}

    public function index(Request $request): View|string
    {
        $employee = $request->user()->employee;
        abort_if($employee === null, 403, __('Your account is not linked to an employee profile.'));

        $applications = Application::query()
            ->with('type')
            ->where('employee_id', $employee->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('application_type_id', $request->integer('type')))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $view = view('self.applications.index', [
            'applications' => $applications,
            'types' => ApplicationType::query()->orderBy('name')->pluck('name', 'id'),
        ]);

        return $request->hasHeader('X-Partial') ? $view->fragment('table') : $view;
    }

    public function create(Request $request): View|RedirectResponse
    {
        abort_if($request->user()->employee === null, 403);

        $types = ApplicationType::query()->where('is_active', true)->orderBy('name')->get();
        $selected = $request->filled('type') ? $types->firstWhere('id', $request->integer('type')) : null;

        if ($selected?->handler->hasDedicatedForm()) {
            return redirect()->route($selected->handler->value === 'leave' ? 'my.leave.index' : 'my.attendance.index')
                ->with('success', __('Please use this form to submit a :type.', ['type' => $selected->name]));
        }

        $selected?->load('fields');

        return view('self.applications.create', ['types' => $types, 'selected' => $selected]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $employee = $request->user()->employee;
        abort_if($employee === null, 403);

        $request->validate(['application_type_id' => ['required', Rule::exists('application_types', 'id')->where('is_active', true)]]);
        $type = ApplicationType::query()->with('fields')->findOrFail($request->integer('application_type_id'));

        abort_if($type->handler->hasDedicatedForm(), 422, __('Please use the dedicated form for this application type.'));

        $data = $request->validate(array_merge([
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:'.config('hr.uploads.max_kb'), 'mimes:'.config('hr.uploads.document_mimes')],
        ], $this->fieldRules($type)), [], $this->fieldAttributes($type));

        $values = [];

        foreach ($type->fields as $field) {
            $values[$field->key] = $request->file('fields.'.$field->key) ?? ($data['fields'][$field->key] ?? null);
        }

        $application = $this->workflow->submit($employee, $type, $data, $values, $request->file('attachments', []), $request->user());

        return $this->respond($request, __('Application submitted (:number).', ['number' => $application->tracking_number]), route('my.applications.show', $application));
    }

    public function show(Request $request, Application $application): View
    {
        Gate::authorize('own', $application);

        $application->load(['type.fields', 'fieldValues.field', 'attachments', 'approvals.role', 'approvals.actor', 'comments.user', 'statusHistories.user', 'leaveRequest.leaveType', 'attendanceCorrection']);

        return view('self.applications.show', ['application' => $application]);
    }

    public function resubmit(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        Gate::authorize('own', $application);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->workflow->resubmit($application, $request->user(), $data);

        return $this->respond($request, __('Application resubmitted.'), route('my.applications.show', $application));
    }

    public function cancel(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        Gate::authorize('own', $application);
        abort_unless((bool) setting('applications.allow_employee_cancel', true), 403);

        $this->workflow->cancel($application, $request->user(), $request->string('remarks')->toString() ?: null);

        return $this->respond($request, __('Application cancelled.'), route('my.applications.show', $application));
    }

    public function comment(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        Gate::authorize('own', $application);
        abort_if(in_array($application->status, [ApplicationStatus::Cancelled], true), 422);

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $this->workflow->comment($application, $request->user(), $data['body']);

        return $this->respond($request, __('Comment added.'), route('my.applications.show', $application));
    }

    public function attachment(Application $application, ApplicationAttachment $attachment): StreamedResponse
    {
        Gate::authorize('own', $application);
        abort_unless($attachment->application_id === $application->id && Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function fieldRules(ApplicationType $type): array
    {
        return $type->fields->mapWithKeys(fn (ApplicationTypeField $field) => ['fields.'.$field->key => $field->validationRules()])->all();
    }

    /**
     * @return array<string, string>
     */
    private function fieldAttributes(ApplicationType $type): array
    {
        return $type->fields->mapWithKeys(fn (ApplicationTypeField $field) => ['fields.'.$field->key => $field->label])->all();
    }
}
