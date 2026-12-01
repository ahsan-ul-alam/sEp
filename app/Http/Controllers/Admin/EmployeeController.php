<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationHandler;
use App\Enums\ApplicationStatus;
use App\Enums\EmploymentStatus;
use App\Enums\EmploymentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmployeeRequest;
use App\Models\Application;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Office;
use App\Models\SalaryComponent;
use App\Models\Shift;
use App\Services\ApplicationWorkflowService;
use App\Services\EmployeeService;
use App\Services\ForceDeleteService;
use App\Services\UserAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    public function __construct(private EmployeeService $employees) {}

    public function index(Request $request): View|string
    {
        $user = $request->user();

        $employees = Employee::query()
            ->with(['department', 'designation', 'office'])
            ->accessibleBy($user)
            ->search($request->string('search')->toString())
            ->when($request->filled('department'), fn ($q) => $q->where('department_id', $request->integer('department')))
            ->when($request->filled('designation'), fn ($q) => $q->where('designation_id', $request->integer('designation')))
            ->when($request->filled('office'), fn ($q) => $q->where('office_id', $request->integer('office')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('employment_type', $request->string('type')))
            ->orderBy('full_name')
            ->paginate(15)
            ->withQueryString();

        $view = view('admin.employees.index', array_merge($this->lookups($request), ['employees' => $employees]));

        return $request->hasHeader('X-Partial') ? $view->fragment('table') : $view;
    }

    public function create(Request $request): View
    {
        return view('admin.employees.form', array_merge($this->lookups($request), ['employee' => new Employee(['status' => EmploymentStatus::Active, 'joining_date' => now()])]));
    }

    public function store(EmployeeRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->employees->create($request->employeeData(), $request->file('photo'), $request->user(), $request->boolean('create_account', true));

        if ($result['temporary_password']) {
            session()->flash('temporary_password', $result['temporary_password']);
        }

        return $this->respond($request, __('Employee :code created.', ['code' => $result['employee']->employee_code]), route('employees.show', $result['employee']));
    }

    public function show(Request $request, Employee $employee): View
    {
        Gate::authorize('view', $employee);

        $employee->load([
            'department', 'designation', 'office', 'reportingManager', 'user.roles', 'documents.uploader',
            'histories' => fn ($q) => $q->with('creator')->latest('effective_date')->latest('id'),
            'salaryStructures' => fn ($q) => $q->with(['components.component', 'creator'])->orderByDesc('effective_from'),
            'shiftAssignments' => fn ($q) => $q->with('shift')->latest('effective_from'),
        ]);

        $executable = Application::query()
            ->with('type')
            ->where('employee_id', $employee->id)
            ->where('status', ApplicationStatus::Approved)
            ->whereHas('type', fn ($q) => $q->whereIn('handler', [ApplicationHandler::Promotion, ApplicationHandler::SalaryIncrement, ApplicationHandler::ShiftChange, ApplicationHandler::Resignation]))
            ->get();

        return view('admin.employees.show', array_merge($this->lookups($request), [
            'employee' => $employee,
            'components' => SalaryComponent::query()->where('is_active', true)->orderBy('type')->orderBy('name')->get(),
            'shifts' => Shift::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'executable' => $executable,
            'temporaryPassword' => session('temporary_password'),
        ]));
    }

    public function edit(Request $request, Employee $employee): View
    {
        Gate::authorize('update', $employee);

        return view('admin.employees.form', array_merge($this->lookups($request), ['employee' => $employee]));
    }

    public function update(EmployeeRequest $request, Employee $employee): JsonResponse|RedirectResponse
    {
        $this->employees->update($employee, $request->employeeData(), $request->file('photo'), $request->user(), __('Updated via employee profile'));

        return $this->respond($request, __('Employee updated.'), route('employees.show', $employee));
    }

    public function destroy(Request $request, Employee $employee): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $employee);

        $request->user()->isSuperAdmin()
            ? app(ForceDeleteService::class)->delete($employee, $request->user())
            : $this->employees->delete($employee);

        return $this->respond($request, __('Employee deleted.'), route('employees.index'));
    }

    /**
     * Record an effective-dated transfer, promotion or status change; optionally executes an approved application.
     */
    public function recordChange(Request $request, Employee $employee, ApplicationWorkflowService $workflow): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $employee);

        $data = $request->validate([
            'change' => ['required', Rule::in(['transfer', 'promotion', 'status'])],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'designation_id' => ['nullable', 'integer', Rule::exists('designations', 'id')],
            'office_id' => ['nullable', 'integer', Rule::exists('offices', 'id')],
            'status' => ['nullable', Rule::enum(EmploymentStatus::class)],
            'exit_date' => ['nullable', 'date'],
            'effective_date' => ['required', 'date'],
            'remarks' => ['required', 'string', 'max:1000'],
            'application_id' => ['nullable', 'integer', Rule::exists('applications', 'id')->where('employee_id', $employee->id)->where('status', ApplicationStatus::Approved->value)],
        ]);

        if ($employee->user_id === $request->user()->id) {
            throw ValidationException::withMessages(['change' => __('You cannot change your own employment record.')]);
        }

        $changes = array_filter([
            'department_id' => $data['department_id'] ?? null,
            'designation_id' => $data['designation_id'] ?? null,
            'office_id' => $data['office_id'] ?? null,
            'status' => $data['status'] ?? null,
            'exit_date' => $data['exit_date'] ?? null,
        ], fn ($v) => $v !== null);

        if ($changes === []) {
            throw ValidationException::withMessages(['change' => __('Select at least one value to change.')]);
        }

        $this->employees->update($employee, $changes, null, $request->user(), $data['remarks'], $data['effective_date'], $data['application_id'] ?? null, $data['change'] === 'promotion');

        if (! empty($data['application_id'])) {
            $workflow->complete(Application::query()->findOrFail($data['application_id']), $request->user(), $data['remarks']);
        }

        return $this->respond($request, __('Employment change recorded.'), route('employees.show', $employee));
    }

    public function account(Request $request, Employee $employee, UserAccountService $accounts): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $employee);
        $action = $request->validate(['action' => ['required', Rule::in(['reset_password', 'activate', 'deactivate'])]])['action'];
        $user = $employee->user;
        abort_if($user === null, 404, __('This employee has no login account.'));

        $message = match ($action) {
            'reset_password' => (function () use ($accounts, $user): string {
                session()->flash('temporary_password', $accounts->resetToTemporaryPassword($user));

                return __('A new temporary password has been generated.');
            })(),
            'activate' => (function () use ($accounts, $user): string {
                $accounts->activate($user);

                return __('Account activated.');
            })(),
            'deactivate' => (function () use ($accounts, $user, $request): string {
                $accounts->deactivate($user, $request->user());

                return __('Account deactivated and sessions ended.');
            })(),
        };

        return $this->respond($request, $message, route('employees.show', $employee));
    }

    public function photo(Request $request, Employee $employee): StreamedResponse
    {
        $user = $request->user();
        $allowed = $user->can('view', $employee);

        abort_unless($allowed && $employee->photo_path && Storage::disk('local')->exists($employee->photo_path), 404);

        return Storage::disk('local')->response($employee->photo_path, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    public function idCard(Employee $employee): View
    {
        Gate::authorize('view', $employee);
        $employee->load(['department', 'designation', 'office']);

        return view('admin.employees.id-card', ['employee' => $employee]);
    }

    /**
     * @return array<string, mixed>
     */
    private function lookups(Request $request): array
    {
        $user = $request->user();

        return [
            'departments' => Department::query()
                ->when(! $user->hasAllDepartmentAccess(), fn ($q) => $q->whereIn('id', $user->managedDepartmentIds() ?: [0]))
                ->orderBy('name')->pluck('name', 'id'),
            'designations' => Designation::query()->orderBy('name')->pluck('name', 'id'),
            'offices' => Office::query()->orderBy('name')->pluck('name', 'id'),
            'managers' => Employee::query()->whereIn('status', [EmploymentStatus::Active, EmploymentStatus::OnLeave])->orderBy('full_name')->get(['id', 'full_name', 'employee_code'])
                ->mapWithKeys(fn ($e) => [$e->id => $e->full_name.' ('.$e->employee_code.')']),
            'statuses' => EmploymentStatus::options(),
            'types' => EmploymentType::options(),
        ];
    }
}
