<?php

namespace App\Support;

use App\Enums\EmploymentStatus;
use App\Enums\HolidayType;
use App\Enums\NoticeStatus;
use App\Enums\PaymentMethod;
use App\Models\Application;
use App\Models\ApplicationType;
use App\Models\Attendance;
use App\Models\AttendanceException;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Notice;
use App\Models\Office;
use App\Models\OfficeNetwork;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Role;
use App\Models\SalaryAdvance;
use App\Models\SalaryComponent;
use App\Models\Shift;
use App\Models\User;
use App\Services\ApplicationWorkflowService;
use App\Services\EmployeeService;
use App\Services\ForceDeleteService;
use App\Services\LeaveService;
use App\Services\NoticeService;
use App\Services\PayrollService;
use App\Services\SalaryPaymentService;
use App\Services\UserAccountService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Registry of bulk actions per resource.
 *
 * Every handler runs once per record and reuses the normal services, policies and
 * business rules; a handler throws ValidationException to skip a record with a reason.
 *
 * Resource shape:
 *   permission: string            Ability required to see/use the resource's bulk bar
 *   query: Closure(User): Builder Records the user may touch (scoping happens here)
 *   label: Closure(Model): string Human label used in skip reasons
 *   actions: array<string, array{label: string, permission?: string, danger?: bool, confirm?: string,
 *            inputs?: array<int, array{name: string, label: string, type: string, options?: Closure(): array<string|int, string>, required?: bool}>,
 *            handle: Closure(Model, array<string, mixed>, User): void}>
 */
class BulkActions
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        $activeToggle = fn (string $what) => [
            'activate' => ['label' => __('Activate'), 'handle' => fn (Model $m) => $m->update(['is_active' => true])],
            'deactivate' => ['label' => __('Deactivate'), 'confirm' => __('Deactivate the selected :what?', ['what' => $what]), 'handle' => fn (Model $m) => $m->update(['is_active' => false])],
        ];

        return [
            'employees' => [
                'permission' => 'employees.view',
                'query' => fn (User $u) => Employee::query()->accessibleBy($u),
                'label' => fn (Employee $e) => $e->full_name.' ('.$e->employee_code.')',
                'actions' => [
                    'status' => [
                        'label' => __('Change status'), 'permission' => 'employees.update',
                        'inputs' => [['name' => 'status', 'label' => __('New status'), 'type' => 'select', 'options' => fn () => EmploymentStatus::options()]],
                        'handle' => fn (Employee $e, array $v, User $u) => $this->changeEmployee($e, ['status' => $v['status']], $u, __('Bulk status change')),
                    ],
                    'department' => [
                        'label' => __('Transfer to department'), 'permission' => 'employees.update',
                        'inputs' => [['name' => 'department_id', 'label' => __('Department'), 'type' => 'select', 'options' => fn () => $this->accessibleDepartments()]],
                        'handle' => function (Employee $e, array $v, User $u): void {
                            if (! $u->hasAllDepartmentAccess() && ! in_array((int) $v['department_id'], $u->managedDepartmentIds(), true)) {
                                throw ValidationException::withMessages(['department_id' => __('You cannot transfer into that department.')]);
                            }

                            $this->changeEmployee($e, ['department_id' => (int) $v['department_id']], $u, __('Bulk department transfer'));
                        },
                    ],
                    'office' => [
                        'label' => __('Move to office'), 'permission' => 'employees.update',
                        'inputs' => [['name' => 'office_id', 'label' => __('Office'), 'type' => 'select', 'options' => fn () => Office::query()->orderBy('name')->pluck('name', 'id')->all()]],
                        'handle' => fn (Employee $e, array $v, User $u) => $this->changeEmployee($e, ['office_id' => (int) $v['office_id']], $u, __('Bulk office transfer')),
                    ],
                    'designation' => [
                        'label' => __('Change designation'), 'permission' => 'employees.update',
                        'inputs' => [['name' => 'designation_id', 'label' => __('Designation'), 'type' => 'select', 'options' => fn () => Designation::query()->orderBy('name')->pluck('name', 'id')->all()]],
                        'handle' => fn (Employee $e, array $v, User $u) => $this->changeEmployee($e, ['designation_id' => (int) $v['designation_id']], $u, __('Bulk designation change')),
                    ],
                    'shift' => [
                        'label' => __('Assign shift'), 'permission' => 'shifts.manage',
                        'inputs' => [
                            ['name' => 'shift_id', 'label' => __('Shift'), 'type' => 'select', 'options' => fn () => Shift::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()],
                            ['name' => 'effective_from', 'label' => __('From'), 'type' => 'date'],
                        ],
                        'handle' => fn (Employee $e, array $v, User $u) => $e->shiftAssignments()->create([
                            'shift_id' => (int) $v['shift_id'], 'effective_from' => $v['effective_from'], 'reason' => __('Bulk assignment'), 'created_by' => $u->id,
                        ]),
                    ],
                    'delete' => [
                        'label' => __('Delete'), 'permission' => 'employees.delete', 'danger' => true,
                        'confirm' => __('Permanently delete the selected employees? Employees with attendance, leave, application or payroll records are skipped.'),
                        'handle' => function (Employee $e, array $v, User $u): void {
                            Gate::forUser($u)->authorize('delete', $e);
                            app(EmployeeService::class)->delete($e);
                        },
                    ],
                ],
            ],

            'departments' => [
                'permission' => 'departments.manage',
                'query' => fn () => Department::query(),
                'label' => fn (Department $d) => $d->name,
                'actions' => $activeToggle(__('departments')) + [
                    'delete' => ['label' => __('Delete'), 'danger' => true, 'confirm' => __('Delete the selected departments? Departments with employees are skipped.'), 'handle' => function (Department $d): void {
                        $this->ensure(! $d->employees()->exists(), __('Has employees.'));
                        $d->delete();
                    }],
                ],
            ],

            'designations' => [
                'permission' => 'designations.manage',
                'query' => fn () => Designation::query(),
                'label' => fn (Designation $d) => $d->name,
                'actions' => $activeToggle(__('designations')) + [
                    'delete' => ['label' => __('Delete'), 'danger' => true, 'confirm' => __('Delete the selected designations? Designations in use are skipped.'), 'handle' => function (Designation $d): void {
                        $this->ensure(! $d->employees()->exists(), __('Assigned to employees.'));
                        $d->delete();
                    }],
                ],
            ],

            'office-networks' => [
                'permission' => 'office_networks.manage',
                'query' => fn () => OfficeNetwork::query(),
                'label' => fn (OfficeNetwork $n) => $n->name.' ('.$n->cidr.')',
                'actions' => $activeToggle(__('networks')) + [
                    'delete' => ['label' => __('Remove'), 'danger' => true, 'confirm' => __('Remove the selected networks? Employees on them will no longer be able to sign in.'), 'handle' => fn (OfficeNetwork $n) => $n->delete()],
                ],
            ],

            'shifts' => [
                'permission' => 'shifts.manage',
                'query' => fn () => Shift::query(),
                'label' => fn (Shift $s) => $s->name,
                'actions' => [
                    'activate' => ['label' => __('Activate'), 'handle' => fn (Shift $s) => $s->update(['is_active' => true])],
                    'deactivate' => ['label' => __('Deactivate'), 'handle' => function (Shift $s): void {
                        $this->ensure(! $s->is_default, __('The default shift cannot be deactivated.'));
                        $s->update(['is_active' => false]);
                    }],
                ],
            ],

            'holidays' => [
                'permission' => 'holidays.manage',
                'query' => fn () => Holiday::query(),
                'label' => fn (Holiday $h) => $h->name,
                'actions' => [
                    'type' => [
                        'label' => __('Change type'),
                        'inputs' => [['name' => 'type', 'label' => __('Type'), 'type' => 'select', 'options' => fn () => HolidayType::options()]],
                        'handle' => fn (Holiday $h, array $v) => $h->update(['type' => $v['type']]),
                    ],
                    'delete' => ['label' => __('Delete'), 'danger' => true, 'confirm' => __('Delete the selected holidays?'), 'handle' => fn (Holiday $h) => $h->delete()],
                ],
            ],

            'leave-types' => [
                'permission' => 'leave.manage',
                'query' => fn () => LeaveType::query(),
                'label' => fn (LeaveType $t) => $t->name,
                'actions' => $activeToggle(__('leave types')),
            ],

            'leave-balances' => [
                'permission' => 'leave.manage',
                'query' => fn (User $u) => LeaveBalance::query()->whereHas('employee', fn (Builder $q) => $q->accessibleBy($u)),
                'label' => fn (LeaveBalance $b) => $b->employee->full_name.' — '.$b->leaveType->name,
                'actions' => [
                    'adjust' => [
                        'label' => __('Adjust balance'),
                        'inputs' => [
                            ['name' => 'days', 'label' => __('Days (+/−, multiples of 0.5)'), 'type' => 'number'],
                            ['name' => 'remarks', 'label' => __('Reason'), 'type' => 'text'],
                        ],
                        'handle' => function (LeaveBalance $b, array $v, User $u): void {
                            $days = (float) $v['days'];
                            $this->ensure($days !== 0.0 && fmod($days * 2, 1.0) === 0.0 && abs($days) <= 365, __('Days must be a non-zero multiple of 0.5.'));
                            $this->ensure($b->employee->user_id !== $u->id, __('You cannot adjust your own balance.'));
                            app(LeaveService::class)->adjust($b, $days, (string) $v['remarks'], $u);
                        },
                    ],
                ],
            ],

            'leave-requests' => [
                'permission' => 'leave.approve',
                'query' => fn (User $u) => LeaveRequest::query()->whereHas('employee', fn (Builder $q) => $q->accessibleBy($u)),
                'label' => fn (LeaveRequest $r) => $r->employee->full_name.' ('.format_date($r->start_date).')',
                'actions' => [
                    'cancel' => [
                        'label' => __('Cancel approved leave'), 'danger' => true, 'confirm' => __('Cancel the selected approved leave and restore balances?'),
                        'inputs' => [['name' => 'reason', 'label' => __('Reason'), 'type' => 'text']],
                        'handle' => function (LeaveRequest $r, array $v, User $u): void {
                            Gate::forUser($u)->authorize('manage', $r);
                            app(LeaveService::class)->cancelApproved($r, $u, (string) $v['reason']);
                        },
                    ],
                ],
            ],

            'salary-components' => [
                'permission' => 'salary.manage',
                'query' => fn () => SalaryComponent::query(),
                'label' => fn (SalaryComponent $c) => $c->name,
                'actions' => $activeToggle(__('components')),
            ],

            'salary-advances' => [
                'permission' => 'salary.manage',
                'query' => fn (User $u) => SalaryAdvance::query()->whereHas('employee', fn (Builder $q) => $q->accessibleBy($u)),
                'label' => fn (SalaryAdvance $a) => $a->employee->full_name.' ('.money($a->amount).')',
                'actions' => [
                    'cancel' => ['label' => __('Cancel'), 'danger' => true, 'confirm' => __('Cancel the selected advances? Advances with recoveries are skipped.'), 'handle' => function (SalaryAdvance $a): void {
                        $this->ensure($a->recovered_amount === 0 && $a->status === SalaryAdvance::STATUS_ACTIVE, __('Already recovering, settled or cancelled.'));
                        $a->update(['status' => SalaryAdvance::STATUS_CANCELLED]);
                    }],
                ],
            ],

            'application-types' => [
                'permission' => 'applications.manage_types',
                'query' => fn () => ApplicationType::query(),
                'label' => fn (ApplicationType $t) => $t->name,
                'actions' => $activeToggle(__('application types')),
            ],

            'applications' => [
                'permission' => 'applications.review',
                'query' => fn (User $u) => Application::query()->with(['employee', 'type', 'approvals'])->visibleToReviewer($u),
                'label' => fn (Application $a) => $a->tracking_number,
                'actions' => [
                    'approve' => [
                        'label' => __('Approve'), 'confirm' => __('Approve the selected applications? Only applications awaiting your step are processed.'),
                        'inputs' => [['name' => 'remarks', 'label' => __('Remarks (optional)'), 'type' => 'text', 'required' => false]],
                        'handle' => fn (Application $a, array $v, User $u) => app(ApplicationWorkflowService::class)->approve($a, $u, $v['remarks'] ?? null),
                    ],
                    'reject' => [
                        'label' => __('Reject'), 'danger' => true, 'confirm' => __('Reject the selected applications?'),
                        'inputs' => [['name' => 'remarks', 'label' => __('Reason for rejection'), 'type' => 'text']],
                        'handle' => fn (Application $a, array $v, User $u) => app(ApplicationWorkflowService::class)->reject($a, $u, (string) $v['remarks']),
                    ],
                    'review' => [
                        'label' => __('Mark under review'),
                        'handle' => fn (Application $a, array $v, User $u) => app(ApplicationWorkflowService::class)->markUnderReview($a, $u),
                    ],
                ],
            ],

            'attendance-exceptions' => [
                'permission' => 'attendance.approve',
                'query' => fn (User $u) => AttendanceException::query()->whereHas('employee', fn (Builder $q) => $q->accessibleBy($u)),
                'label' => fn (AttendanceException $e) => $e->employee->full_name,
                'actions' => [
                    'revoke' => ['label' => __('Revoke'), 'danger' => true, 'confirm' => __('Revoke the selected exceptions?'), 'handle' => function (AttendanceException $e): void {
                        $this->ensure($e->revoked_at === null, __('Already revoked.'));
                        $e->update(['revoked_at' => now()]);
                    }],
                ],
            ],

            'payrolls' => [
                'permission' => 'payroll.view',
                'query' => fn (User $u) => Payroll::query()->with(['period', 'employee'])->whereHas('employee', fn (Builder $q) => $q->accessibleBy($u)),
                'label' => fn (Payroll $p) => $p->employee->full_name,
                'actions' => [
                    'recalculate' => [
                        'label' => __('Recalculate'), 'permission' => 'payroll.prepare',
                        'handle' => function (Payroll $p, array $v, User $u): void {
                            $reason = app(PayrollService::class)->recalculate($p, $u);
                            $this->ensure($reason === null, (string) $reason);
                        },
                    ],
                    'pay' => [
                        'label' => __('Record full payment'), 'permission' => 'payroll.pay',
                        'confirm' => __('Record a payment of the full outstanding amount for each selected payroll?'),
                        'inputs' => [
                            ['name' => 'method', 'label' => __('Method'), 'type' => 'select', 'options' => fn () => PaymentMethod::options()],
                            ['name' => 'paid_on', 'label' => __('Payment date'), 'type' => 'date'],
                            ['name' => 'reference_prefix', 'label' => __('Reference prefix (payroll ID is appended)'), 'type' => 'text', 'required' => false],
                        ],
                        'handle' => function (Payroll $p, array $v, User $u): void {
                            $this->ensure($p->outstanding() > 0, __('Nothing outstanding.'));
                            $prefix = trim((string) ($v['reference_prefix'] ?? ''));
                            $this->ensure($prefix !== '' || ! in_array($v['method'], [PaymentMethod::BankTransfer->value, PaymentMethod::MobileFinancialService->value], true), __('A reference prefix is required for bank and mobile payments.'));
                            $this->ensure($v['paid_on'] <= now()->toDateString(), __('Payment date cannot be in the future.'));

                            app(SalaryPaymentService::class)->record($p, [
                                'amount' => $p->outstanding(), 'paid_on' => $v['paid_on'], 'method' => $v['method'],
                                'transaction_reference' => $prefix !== '' ? $prefix.'-'.$p->id : null, 'remarks' => __('Bulk payment'),
                            ], null, $u);
                        },
                    ],
                ],
            ],

            'notices' => [
                'permission' => 'notices.manage',
                'query' => fn () => Notice::query(),
                'label' => fn (Notice $n) => $n->title,
                'actions' => [
                    'publish' => ['label' => __('Publish'), 'handle' => function (Notice $n): void {
                        $n->update(['status' => NoticeStatus::Published, 'publish_at' => $n->publish_at ?? now()]);
                        app(NoticeService::class)->notifyIfLive($n);
                    }],
                    'draft' => ['label' => __('Move to draft'), 'handle' => fn (Notice $n) => $n->update(['status' => NoticeStatus::Draft])],
                    'delete' => ['label' => __('Delete'), 'danger' => true, 'confirm' => __('Delete the selected notices?'), 'handle' => function (Notice $n): void {
                        if ($n->attachment_path) {
                            Storage::disk('local')->delete($n->attachment_path);
                        }

                        $n->delete();
                    }],
                ],
            ],

            'users' => [
                'permission' => 'users.manage',
                'query' => fn () => User::query(),
                'label' => fn (User $u) => $u->name.' ('.$u->email.')',
                'actions' => [
                    'activate' => ['label' => __('Activate'), 'handle' => fn (User $target) => app(UserAccountService::class)->activate($target)],
                    'deactivate' => ['label' => __('Deactivate'), 'danger' => true, 'confirm' => __('Deactivate the selected accounts? They are signed out immediately.'),
                        'handle' => function (User $target, array $v, User $u): void {
                            $this->ensure($target->is_active, __('Already inactive.'));
                            app(UserAccountService::class)->deactivate($target, $u);
                        }],
                    'add_role' => [
                        'label' => __('Add role'),
                        'inputs' => [['name' => 'role_id', 'label' => __('Role'), 'type' => 'select', 'options' => fn () => Role::query()->orderBy('name')->pluck('name', 'id')->all()]],
                        'handle' => fn (User $target, array $v, User $u) => app(UserAccountService::class)->syncRoles($target, array_values(array_unique([...$target->roles()->pluck('roles.id')->all(), (int) $v['role_id']])), $u),
                    ],
                    'remove_role' => [
                        'label' => __('Remove role'),
                        'inputs' => [['name' => 'role_id', 'label' => __('Role'), 'type' => 'select', 'options' => fn () => Role::query()->orderBy('name')->pluck('name', 'id')->all()]],
                        'handle' => fn (User $target, array $v, User $u) => app(UserAccountService::class)->syncRoles($target, array_values(array_diff($target->roles()->pluck('roles.id')->all(), [(int) $v['role_id']])), $u),
                    ],
                ],
            ],

            'roles' => [
                'permission' => 'roles.manage',
                'query' => fn () => Role::query(),
                'label' => fn (Role $r) => $r->name,
                'actions' => [
                    'delete' => ['label' => __('Delete'), 'danger' => true, 'confirm' => __('Delete the selected roles? System roles and roles with users are skipped.'), 'handle' => function (Role $r): void {
                        $this->ensure(! $r->is_system, __('System role.'));
                        $this->ensure(! $r->users()->exists(), __('Assigned to users.'));
                        $r->delete();
                    }],
                ],
            ],
        ];
    }

    /**
     * Resources whose "delete" action force-deletes (with dependents) when run by a Super Admin.
     */
    private const FORCE_DELETABLE = [
        'employees', 'departments', 'designations', 'offices', 'office-networks', 'shifts', 'holidays', 'leave-types',
        'leave-balances', 'leave-requests', 'salary-components', 'salary-advances', 'application-types', 'applications',
        'attendance-exceptions', 'attendances', 'payrolls', 'payroll-periods', 'notices', 'users', 'roles',
    ];

    /**
     * Definitions with Super Admin force-delete applied to every deletable resource.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        $definitions = $this->definitions() + $this->superAdminOnlyResources();

        foreach (self::FORCE_DELETABLE as $key) {
            $guarded = $definitions[$key]['actions']['delete']['handle'] ?? null;
            $existing = $definitions[$key]['actions']['delete'] ?? [];

            $definitions[$key]['actions']['delete'] = array_merge($existing, [
                'label' => __('Delete'),
                'danger' => true,
                'super_admin_only' => $guarded === null,
                'force_confirm' => __('Permanently delete the selected records AND everything linked to them (attendance, leave, applications, payroll, payments, files…)? This cannot be undone.'),
                'handle' => function (Model $model, array $values, User $user) use ($guarded): void {
                    if ($user->isSuperAdmin()) {
                        app(ForceDeleteService::class)->delete($model, $user);

                        return;
                    }

                    $this->ensure($guarded !== null, __('Only a Super Admin can delete this.'));
                    $guarded($model, $values, $user);
                },
            ]);
        }

        return $definitions;
    }

    /**
     * Lists that only a Super Admin may bulk-manage (deletion is added by all()).
     *
     * @return array<string, array<string, mixed>>
     */
    private function superAdminOnlyResources(): array
    {
        return [
            'payroll-periods' => [
                'permission' => 'payroll.view',
                'query' => fn () => PayrollPeriod::query(),
                'label' => fn (PayrollPeriod $p) => $p->label(),
                'actions' => [],
            ],
            'attendances' => [
                'permission' => 'attendance.view',
                'query' => fn (User $u) => Attendance::query()->whereHas('employee', fn (Builder $q) => $q->accessibleBy($u)),
                'label' => fn (Attendance $a) => format_date($a->work_date),
                'actions' => [],
            ],
            'offices' => [
                'permission' => 'offices.manage',
                'query' => fn () => Office::query(),
                'label' => fn (Office $o) => $o->name,
                'actions' => [
                    'activate' => ['label' => __('Activate'), 'handle' => fn (Office $o) => $o->update(['is_active' => true])],
                    'deactivate' => ['label' => __('Deactivate'), 'handle' => fn (Office $o) => $o->update(['is_active' => false])],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resource(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * Actions of a resource the user may run, with input options resolved (for the bulk bar).
     *
     * @return array<string, array<string, mixed>>
     */
    public function actionsFor(string $key, User $user): array
    {
        $resource = $this->resource($key);

        if ($resource === null || ! $user->can($resource['permission'])) {
            return [];
        }

        $isSuperAdmin = $user->isSuperAdmin();

        return collect($resource['actions'])
            ->filter(fn (array $action) => ($isSuperAdmin || empty($action['super_admin_only']))
                && (! isset($action['permission']) || $user->can($action['permission'])))
            ->map(fn (array $action) => [
                'label' => $action['label'],
                'danger' => $action['danger'] ?? false,
                'confirm' => ($isSuperAdmin && isset($action['force_confirm'])) ? $action['force_confirm'] : ($action['confirm'] ?? null),
                'inputs' => collect($action['inputs'] ?? [])->map(fn (array $input) => [
                    'name' => $input['name'],
                    'label' => $input['label'],
                    'type' => $input['type'],
                    'required' => $input['required'] ?? true,
                    'options' => isset($input['options']) ? ($input['options'] instanceof Closure ? ($input['options'])() : $input['options']) : [],
                ])->all(),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function changeEmployee(Employee $employee, array $changes, User $actor, string $remarks): void
    {
        Gate::forUser($actor)->authorize('update', $employee);
        $this->ensure($employee->user_id !== $actor->id, __('You cannot change your own employment record.'));

        app(EmployeeService::class)->update($employee, $changes, null, $actor, $remarks);
    }

    /**
     * @return array<int, string>
     */
    private function accessibleDepartments(): array
    {
        $user = auth()->user();

        return Department::query()
            ->when($user && ! $user->hasAllDepartmentAccess(), fn (Builder $q) => $q->whereIn('id', $user->managedDepartmentIds() ?: [0]))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    private function ensure(bool $condition, string $reason): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['record' => $reason]);
        }
    }
}
