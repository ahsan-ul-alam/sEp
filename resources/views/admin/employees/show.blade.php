<x-layouts.app :title="$employee->full_name">
    @php
        $canUpdate = auth()->user()->can('update', $employee);
        $canSensitive = auth()->user()->can('viewSensitive', $employee);
        $canDocs = auth()->user()->can('viewDocuments', $employee);
        $canSalary = auth()->user()->can('viewSalary', $employee);
        $tabs = array_filter([
            'overview' => __('Overview'),
            'documents' => $canDocs ? __('Documents') : null,
            'history' => __('Employment history'),
            'salary' => $canSalary ? __('Salary') : null,
            'shift' => __('Shift'),
            'account' => auth()->user()->can('users.manage') ? __('Account') : null,
        ]);
    @endphp

    <x-page-header :title="$employee->full_name" :subtitle="$employee->employee_code.' · '.($employee->designation?->name ?? __('No designation'))" :back="route('employees.index')">
        <a href="{{ route('employees.id-card', $employee) }}" class="btn btn-secondary"><x-icon name="id" class="size-4" />{{ __('ID Card') }}</a>
        @can('attendance.view')
            <a href="{{ route('attendance.employee', $employee) }}" class="btn btn-secondary"><x-icon name="clock" class="size-4" />{{ __('Attendance') }}</a>
        @endcan
        @if ($canUpdate)
            <a href="{{ route('employees.edit', $employee) }}" class="btn btn-primary"><x-icon name="pencil" class="size-4" />{{ __('Edit') }}</a>
        @endif
    </x-page-header>

    @if ($temporaryPassword)
        <div class="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200" role="alert">
            <p class="font-semibold">{{ __('Temporary password (shown once)') }}</p>
            <p class="mt-1">{{ __('Share this securely with the employee. They must change it at first login.') }}</p>
            <p class="mt-2 inline-block rounded-lg bg-white px-3 py-1.5 font-mono text-base tracking-wider dark:bg-slate-900">{{ $temporaryPassword }}</p>
        </div>
    @endif

    <div x-data="{ tab: 'overview' }">
        <div class="no-print mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-slate-800" role="tablist">
            @foreach ($tabs as $key => $label)
                <button type="button" role="tab" class="-mb-px border-b-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap"
                    :class="tab === '{{ $key }}' ? 'border-brand-600 text-brand-700 dark:text-brand-100' : 'border-transparent muted hover:text-slate-900 dark:hover:text-white'"
                    :aria-selected="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'">{{ $label }}</button>
            @endforeach
        </div>

        {{-- Overview --}}
        <div x-show="tab === 'overview'" class="grid gap-6 lg:grid-cols-3">
            <x-card class="lg:col-span-1">
                <div class="flex flex-col items-center text-center">
                    @if ($employee->photo_path)
                        <img src="{{ route('employees.photo', $employee) }}" alt="" class="size-24 rounded-3xl object-cover">
                    @else
                        <span class="grid size-24 place-items-center rounded-3xl bg-brand-100 text-2xl font-semibold text-brand-700">{{ $employee->initials() }}</span>
                    @endif
                    <p class="mt-3 font-semibold">{{ $employee->full_name }}</p>
                    <p class="text-sm muted">{{ $employee->email }}</p>
                    <div class="mt-2"><x-status :value="$employee->status" /></div>
                </div>
                <dl class="mt-6 divide-y divide-slate-100 dark:divide-slate-800">
                    <div class="dl-row"><dt>{{ __('Department') }}</dt><dd>{{ $employee->department?->name ?? '—' }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Office') }}</dt><dd>{{ $employee->office?->name ?? '—' }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Manager') }}</dt><dd>{{ $employee->reportingManager?->full_name ?? '—' }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Type') }}</dt><dd>{{ $employee->employment_type->label() }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Joined') }}</dt><dd>{{ format_date($employee->joining_date) }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Probation') }}</dt><dd>{{ $employee->probation_months }} {{ __('months') }}</dd></div>
                    <div class="dl-row"><dt>{{ __('Confirmed') }}</dt><dd>{{ format_date($employee->confirmation_date) }}</dd></div>
                    @if ($employee->exit_date)<div class="dl-row"><dt>{{ __('Exit date') }}</dt><dd>{{ format_date($employee->exit_date) }}</dd></div>@endif
                </dl>
            </x-card>
            <div class="space-y-6 lg:col-span-2">
                <x-card :title="__('Personal details')">
                    @if ($canSensitive)
                        <dl class="grid gap-x-8 sm:grid-cols-2">
                            <div class="dl-row"><dt>{{ __('Phone') }}</dt><dd>{{ $employee->phone ?? '—' }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Date of birth') }}</dt><dd>{{ format_date($employee->date_of_birth) }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Gender') }}</dt><dd>{{ $employee->gender ? __(ucfirst($employee->gender)) : '—' }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Blood group') }}</dt><dd>{{ $employee->blood_group ?? '—' }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Present address') }}</dt><dd>{{ $employee->present_address ?? '—' }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Permanent address') }}</dt><dd>{{ $employee->permanent_address ?? '—' }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Emergency contact') }}</dt><dd>{{ $employee->emergency_contact_name ?? '—' }} {{ $employee->emergency_contact_phone }} @if ($employee->emergency_contact_relation)({{ $employee->emergency_contact_relation }})@endif</dd></div>
                        </dl>
                    @else
                        <p class="text-sm muted">{{ __('You do not have permission to view sensitive personal information.') }}</p>
                    @endif
                </x-card>
                @if ($canSensitive)
                    <x-card :title="__('Payment information')">
                        <dl class="grid gap-x-8 sm:grid-cols-2">
                            <div class="dl-row"><dt>{{ __('Method') }}</dt><dd>{{ $employee->payment_method ? \App\Enums\PaymentMethod::from($employee->payment_method)->label() : '—' }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Bank') }}</dt><dd>{{ $employee->bank_name ?? '—' }} {{ $employee->bank_branch }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Account name') }}</dt><dd>{{ $employee->bank_account_name ?? '—' }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Account number') }}</dt><dd class="font-mono">{{ $employee->maskedAccountNumber() ?? '—' }}</dd></div>
                        </dl>
                    </x-card>
                @endif

                @if ($canUpdate && $executable->isNotEmpty())
                    <x-card :title="__('Approved applications awaiting execution')" :subtitle="__('Approval never changes records automatically. Record the change below and link the application.')">
                        <ul class="space-y-2 text-sm">
                            @foreach ($executable as $app)
                                <li class="flex justify-between"><a class="link" href="{{ route('applications.show', $app) }}">{{ $app->tracking_number }} — {{ $app->type->name }}</a><span class="muted">{{ format_date($app->decided_at) }}</span></li>
                            @endforeach
                        </ul>
                    </x-card>
                @endif

                @if ($canUpdate && auth()->user()->employee?->id !== $employee->id)
                    <x-card :title="__('Record transfer, promotion or status change')">
                        <x-ajax-form :action="route('employees.change', $employee)" class="grid gap-4 sm:grid-cols-2" :reload="true">
                            <x-select name="change" :label="__('Change type')" :options="['transfer' => __('Department / office transfer'), 'promotion' => __('Promotion / designation change'), 'status' => __('Status change')]" required />
                            <x-input name="effective_date" type="date" :label="__('Effective date')" :value="now()->toDateString()" required />
                            <x-select name="department_id" :label="__('New department')" :options="$departments" placeholder="—" />
                            <x-select name="office_id" :label="__('New office')" :options="$offices" placeholder="—" />
                            <x-select name="designation_id" :label="__('New designation')" :options="$designations" placeholder="—" />
                            <x-select name="status" :label="__('New status')" :options="$statuses" placeholder="—" />
                            <x-input name="exit_date" type="date" :label="__('Exit date (resignation/termination)')" />
                            <x-select name="application_id" :label="__('Executes approved application')" :options="$executable->mapWithKeys(fn ($a) => [$a->id => $a->tracking_number.' — '.$a->type->name])" placeholder="—" />
                            <x-textarea name="remarks" :label="__('Remarks')" required class="sm:col-span-2" />
                            <div class="flex justify-end sm:col-span-2"><x-submit>{{ __('Record change') }}</x-submit></div>
                        </x-ajax-form>
                    </x-card>
                @endif

                @can('delete', $employee)
                    <x-card :title="__('Danger zone')">
                        @if (auth()->user()->isSuperAdmin())
                            <p class="mb-3 text-sm muted">{{ __('As Super Admin, deleting removes this employee, their login and ALL their attendance, leave, applications, payroll, payments and documents. This cannot be undone.') }}</p>
                        @else
                            <p class="mb-3 text-sm muted">{{ __('Employees with attendance, leave, application or payroll records cannot be deleted. Change their status instead.') }}</p>
                        @endif
                        <x-ajax-form :action="route('employees.destroy', $employee)" method="DELETE" :confirm="auth()->user()->isSuperAdmin() ? __('Permanently delete this employee and EVERYTHING linked to them?') : __('Permanently delete this employee and their login account?')" :danger="true">
                            <x-submit variant="danger">{{ __('Delete employee') }}</x-submit>
                        </x-ajax-form>
                    </x-card>
                @endcan
            </div>
        </div>

        {{-- Documents --}}
        @if ($canDocs)
            <div x-show="tab === 'documents'" x-cloak class="space-y-6">
                <x-card :title="__('Private documents')" :padding="false">
                    @if ($employee->documents->isEmpty())
                        <x-empty :title="__('No documents uploaded')" icon="document" />
                    @else
                        <div class="table-wrap"><table class="table">
                            <thead><tr><th>{{ __('Title') }}</th><th>{{ __('Category') }}</th><th>{{ __('Uploaded') }}</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($employee->documents as $document)
                                    <tr>
                                        <td>{{ $document->title }}<span class="block text-xs muted">{{ $document->original_name }} · {{ number_format($document->size / 1024) }} KB</span></td>
                                        <td>{{ $document->category ?? '—' }}</td>
                                        <td>{{ format_date($document->created_at) }}<span class="block text-xs muted">{{ $document->uploader?->name }}</span></td>
                                        <td class="text-right whitespace-nowrap">
                                            <a href="{{ route('employees.documents.download', [$employee, $document]) }}" class="btn btn-ghost btn-sm"><x-icon name="download" class="size-4" /></a>
                                            @can('manageDocuments', $employee)
                                                <x-ajax-form :action="route('employees.documents.destroy', [$employee, $document])" method="DELETE" :confirm="__('Delete this document?')" :danger="true" :reload="true" class="inline">
                                                    <x-submit variant="ghost" class="btn-sm text-red-600" :aria-label="__('Delete')"><x-icon name="trash" class="size-4" /></x-submit>
                                                </x-ajax-form>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                    @endif
                </x-card>
                @can('manageDocuments', $employee)
                    <x-card :title="__('Upload document')">
                        <x-ajax-form :action="route('employees.documents.store', $employee)" :files="true" class="grid gap-4 sm:grid-cols-3" :reload="true">
                            <x-input name="title" :label="__('Title')" required />
                            <x-select name="category" :label="__('Category')" :options="array_combine($c = ['Identity', 'Contract', 'Certificate', 'Medical', 'Other'], $c)" />
                            <x-input name="document" type="file" :label="__('File')" required :help="__('PDF, image or Word, max :size MB.', ['size' => intdiv(config('hr.uploads.max_kb'), 1024)])" />
                            <div class="flex justify-end sm:col-span-3"><x-submit>{{ __('Upload') }}</x-submit></div>
                        </x-ajax-form>
                    </x-card>
                @endcan
            </div>
        @endif

        {{-- History --}}
        <div x-show="tab === 'history'" x-cloak>
            <x-card :title="__('Employment history')">
                @forelse ($employee->histories as $history)
                    <div class="flex gap-4 border-b border-slate-100 py-3 text-sm last:border-0 dark:border-slate-800">
                        <div class="w-28 shrink-0 text-xs muted">{{ format_date($history->effective_date) }}</div>
                        <div class="min-w-0">
                            <p class="font-medium">{{ $history->change_type->label() }}</p>
                            <p class="text-xs muted">
                                @foreach (($history->new_values ?? []) as $key => $value)
                                    {{ \Illuminate\Support\Str::headline(str_replace('_id', '', $key)) }}: {{ $history->old_values[$key] ?? '—' }} → <strong>{{ $value ?? '—' }}</strong>@if (! $loop->last); @endif
                                @endforeach
                            </p>
                            @if ($history->remarks)<p class="mt-1 text-xs">{{ $history->remarks }}</p>@endif
                            <p class="mt-1 text-[11px] text-slate-400">{{ $history->creator?->name ?? __('System') }}</p>
                        </div>
                    </div>
                @empty
                    <x-empty :title="__('No history yet')" icon="list" />
                @endforelse
            </x-card>
        </div>

        {{-- Salary --}}
        @if ($canSalary)
            <div x-show="tab === 'salary'" x-cloak class="space-y-6">
                <x-card :title="__('Salary structures & revisions')">
                    @forelse ($employee->salaryStructures as $structure)
                        <div class="border-b border-slate-100 py-3 last:border-0 dark:border-slate-800">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold">{{ __('Effective :date', ['date' => format_date($structure->effective_from)]) }} <x-badge>{{ \Illuminate\Support\Str::headline($structure->revision_type) }}</x-badge></p>
                                <p class="text-sm">{{ __('Basic') }}: <strong>{{ money($structure->basic_salary) }}</strong></p>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-2 text-xs">
                                @foreach ($structure->components as $line)
                                    <x-badge :color="$line->component->type->value === 'earning' ? 'green' : 'red'">{{ $line->component->name }}: {{ $line->describe() }}@unless ($line->is_recurring) ({{ $line->applies_to_period }})@endunless</x-badge>
                                @endforeach
                            </div>
                            @if ($structure->remarks)<p class="mt-1 text-xs muted">{{ $structure->remarks }} — {{ $structure->creator?->name }}</p>@endif
                        </div>
                    @empty
                        <x-empty :title="__('No salary structure')" :message="__('Payroll cannot be calculated until a salary structure is added.')" icon="banknotes" />
                    @endforelse
                </x-card>

                @can('salary.manage')
                    @if (auth()->user()->employee?->id !== $employee->id)
                        @php $latest = $employee->salaryStructures->first(); @endphp
                        <x-card :title="$latest ? __('New salary revision') : __('Initial salary structure')" :subtitle="__('Creates a new effective-dated structure. Existing structures and approved payroll are never modified.')">
                            <x-ajax-form :action="route('employees.salary.store', $employee)" class="space-y-4" :reload="true">
                                <div class="grid gap-4 sm:grid-cols-3">
                                    <x-input name="effective_from" type="date" :label="__('Effective from')" :value="now()->startOfMonth()->toDateString()" required />
                                    <x-input name="basic_salary" type="number" step="0.01" min="0" :label="__('Basic salary (monthly)')" :value="$latest ? \App\Support\Money::toDecimal($latest->basic_salary) : null" required />
                                    <x-select name="revision_type" :label="__('Revision type')" :options="['increment' => __('Increment'), 'promotion' => __('Promotion'), 'adjustment' => __('Adjustment'), 'initial' => __('Initial')]" />
                                </div>
                                <div class="table-wrap rounded-xl border border-slate-200 dark:border-slate-800">
                                    <table class="table">
                                        <thead><tr><th>{{ __('Include') }}</th><th>{{ __('Component') }}</th><th>{{ __('Calculation') }}</th><th>{{ __('Amount / %') }}</th><th>{{ __('One-time month') }}</th></tr></thead>
                                        <tbody>
                                            @foreach ($components as $i => $salaryComponent)
                                                @php $existing = $latest?->components->firstWhere('salary_component_id', $salaryComponent->id); @endphp
                                                <tr>
                                                    <td>
                                                        <input type="hidden" name="components[{{ $i }}][salary_component_id]" value="{{ $salaryComponent->id }}">
                                                        <input type="checkbox" name="components[{{ $i }}][enabled]" value="1" @checked($existing) class="size-4 rounded border-slate-300 text-brand-600" aria-label="{{ __('Include :c', ['c' => $salaryComponent->name]) }}">
                                                    </td>
                                                    <td>{{ $salaryComponent->name }} <x-badge :color="$salaryComponent->type->value === 'earning' ? 'green' : 'red'">{{ $salaryComponent->type->label() }}</x-badge></td>
                                                    <td>
                                                        <select name="components[{{ $i }}][calculation_type]" class="input py-1" aria-label="{{ __('Calculation') }}">
                                                            @foreach (\App\Enums\CalculationType::options() as $v => $l)
                                                                <option value="{{ $v }}" @selected(($existing?->calculation_type ?? $salaryComponent->calculation_type)->value === $v)>{{ $l }}</option>
                                                            @endforeach
                                                        </select>
                                                    </td>
                                                    <td><input type="number" step="0.01" min="0" name="components[{{ $i }}][value]" class="input py-1" aria-label="{{ __('Value') }}"
                                                        value="{{ $existing ? ($existing->calculation_type->value === 'fixed' ? \App\Support\Money::toDecimal($existing->amount) : \App\Support\Money::bpsToPercent($existing->percentage_bps)) : '' }}"></td>
                                                    <td>
                                                        @unless ($salaryComponent->is_recurring)
                                                            <input type="month" name="components[{{ $i }}][applies_to_period]" class="input py-1" aria-label="{{ __('Month') }}">
                                                        @else
                                                            <span class="text-xs muted">{{ __('Recurring') }}</span>
                                                        @endunless
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <x-textarea name="remarks" :label="__('Reason / remarks')" required rows="2" />
                                <div class="flex justify-end"><x-submit>{{ __('Save salary structure') }}</x-submit></div>
                            </x-ajax-form>
                        </x-card>
                    @endif
                @endcan
            </div>
        @endif

        {{-- Shift --}}
        <div x-show="tab === 'shift'" x-cloak class="space-y-6">
            <x-card :title="__('Shift assignments')">
                @forelse ($employee->shiftAssignments as $assignment)
                    <div class="flex justify-between border-b border-slate-100 py-2.5 text-sm last:border-0 dark:border-slate-800">
                        <span>{{ $assignment->shift->name }} @if ($assignment->is_temporary)<x-badge color="amber">{{ __('Temporary') }}</x-badge>@endif</span>
                        <span class="muted">{{ format_date($assignment->effective_from) }} – {{ $assignment->effective_to ? format_date($assignment->effective_to) : __('ongoing') }}</span>
                    </div>
                @empty
                    <p class="text-sm muted">{{ __('No employee-specific shift. The department or company default shift applies.') }}</p>
                @endforelse
            </x-card>
            @can('shifts.manage')
                <x-card :title="__('Assign shift')">
                    <x-ajax-form :action="route('employees.shift.store', $employee)" class="grid gap-4 sm:grid-cols-4" :reload="true">
                        <x-select name="shift_id" :label="__('Shift')" :options="$shifts" required />
                        <x-input name="effective_from" type="date" :label="__('From')" :value="now()->toDateString()" required />
                        <x-input name="effective_to" type="date" :label="__('To (optional)')" />
                        <x-checkbox name="is_temporary" :label="__('Temporary')" class="sm:mt-7" />
                        <x-input name="reason" :label="__('Reason')" class="sm:col-span-3" />
                        <div class="flex items-end justify-end"><x-submit>{{ __('Assign') }}</x-submit></div>
                    </x-ajax-form>
                </x-card>
            @endcan
        </div>

        {{-- Account --}}
        @can('users.manage')
            <div x-show="tab === 'account'" x-cloak>
                <x-card :title="__('Login account')">
                    @if ($employee->user)
                        <dl class="mb-4 divide-y divide-slate-100 dark:divide-slate-800">
                            <div class="dl-row"><dt>{{ __('Username') }}</dt><dd>{{ $employee->user->email }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Status') }}</dt><dd>@if ($employee->user->is_active)<x-badge color="green">{{ __('Active') }}</x-badge>@else<x-badge color="red">{{ __('Inactive') }}</x-badge>@endif</dd></div>
                            <div class="dl-row"><dt>{{ __('Roles') }}</dt><dd>{{ $employee->user->roles->pluck('name')->implode(', ') ?: '—' }}</dd></div>
                            <div class="dl-row"><dt>{{ __('Last login') }}</dt><dd>{{ format_datetime($employee->user->last_login_at) }}</dd></div>
                        </dl>
                        <div class="flex flex-wrap gap-2">
                            <x-ajax-form :action="route('employees.account', $employee)" :confirm="__('Generate a new temporary password? Current sessions will end.')" :reload="true">
                                <input type="hidden" name="action" value="reset_password"><x-submit variant="secondary">{{ __('Reset to temporary password') }}</x-submit>
                            </x-ajax-form>
                            <x-ajax-form :action="route('employees.account', $employee)" :confirm="$employee->user->is_active ? __('Deactivate this account? The user is signed out immediately.') : __('Activate this account?')" :danger="$employee->user->is_active" :reload="true">
                                <input type="hidden" name="action" value="{{ $employee->user->is_active ? 'deactivate' : 'activate' }}">
                                <x-submit :variant="$employee->user->is_active ? 'danger' : 'success'">{{ $employee->user->is_active ? __('Deactivate account') : __('Activate account') }}</x-submit>
                            </x-ajax-form>
                            <a href="{{ route('users.edit', $employee->user) }}" class="btn btn-secondary">{{ __('Manage roles') }}</a>
                        </div>
                    @else
                        <p class="text-sm muted">{{ __('This employee has no login account.') }}</p>
                    @endif
                </x-card>
            </div>
        @endcan
    </div>
</x-layouts.app>
