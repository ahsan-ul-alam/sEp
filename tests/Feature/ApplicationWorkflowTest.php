<?php

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\ApplicationType;
use App\Models\AttendanceException;
use App\Models\AuditLog;
use App\Models\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('local');
    $this->employee = employeeWithAccount();
});

function customType(array $attributes = [], array $fields = []): ApplicationType
{
    $type = ApplicationType::factory()->create(array_merge([
        'approver_role_id' => Role::query()->where('slug', 'hr-manager')->value('id'),
    ], $attributes));

    foreach ($fields as $i => $field) {
        $type->fields()->create($field + ['sort_order' => $i]);
    }

    return $type;
}

function submitApplication(ApplicationType $type, array $data = [], $user = null): TestResponse
{
    return test()->actingAs($user ?? test()->employee->user->fresh())->post(route('my.applications.store'), array_merge([
        'application_type_id' => $type->id,
        'subject' => 'Request',
        'description' => 'Details',
    ], $data), ['Accept' => 'application/json']);
}

test('an administrator creates a custom application type with structured fields', function () {
    $admin = userWithRoles('super-admin');

    $this->actingAs($admin)->postJson(route('application-types.store'), [
        'name' => 'Training Request',
        'approver_role_id' => Role::query()->where('slug', 'hr-manager')->value('id'),
        'requires_manager_approval' => 1,
        'is_active' => 1,
        'fields' => [
            ['label' => 'Course name', 'type' => 'text', 'is_required' => 1],
            ['label' => 'Provider', 'type' => 'select', 'options' => 'Internal, External', 'is_required' => 0],
        ],
    ])->assertOk();

    $type = ApplicationType::query()->where('name', 'Training Request')->sole();
    expect($type->fields()->pluck('key')->all())->toBe(['course_name', 'provider'])
        ->and($type->fields()->where('key', 'provider')->first()->options)->toBe(['Internal', 'External']);
});

test('custom applications validate required structured fields', function () {
    $type = customType([], [['label' => 'Purpose', 'key' => 'purpose', 'type' => 'select', 'options' => ['Bank', 'Visa'], 'is_required' => true]]);

    submitApplication($type)->assertUnprocessable()->assertJsonValidationErrors('fields.purpose');
    submitApplication($type, ['fields' => ['purpose' => 'Other']])->assertUnprocessable()->assertJsonValidationErrors('fields.purpose');
    submitApplication($type, ['fields' => ['purpose' => 'Visa']])->assertOk();

    $application = Application::query()->sole();
    expect($application->status)->toBe(ApplicationStatus::Submitted)
        ->and($application->fieldValue('purpose'))->toBe('Visa')
        ->and($application->tracking_number)->toStartWith('APP-');
});

test('attachments are validated for type and size', function () {
    $type = customType(['requires_attachment' => true]);

    submitApplication($type)->assertUnprocessable()->assertJsonValidationErrors('attachments');
    submitApplication($type, ['attachments' => [UploadedFile::fake()->create('virus.exe', 10)]])->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
    submitApplication($type, ['attachments' => [UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')]])->assertUnprocessable();
    submitApplication($type, ['attachments' => [UploadedFile::fake()->create('ok.pdf', 100, 'application/pdf')]])->assertOk();
});

test('multi-step approval passes through manager, HR and final approver in order', function () {
    $type = customType([
        'requires_manager_approval' => true,
        'final_approver_role_id' => Role::query()->where('slug', 'accounts-manager')->value('id'),
    ]);
    $manager = userWithRoles('department-manager');
    $manager->managedDepartments()->attach($this->employee->department_id);
    $hr = userWithRoles('hr-manager');
    $accounts = userWithRoles('accounts-manager');

    submitApplication($type)->assertOk();
    $application = Application::query()->sole();

    $this->actingAs($hr)->postJson(route('applications.approve', $application))->assertForbidden();
    $this->actingAs($manager->fresh())->postJson(route('applications.approve', $application))->assertOk();
    expect($application->fresh()->status)->toBe(ApplicationStatus::PendingApproval);

    $this->actingAs($accounts)->postJson(route('applications.approve', $application))->assertForbidden();
    $this->actingAs($hr)->postJson(route('applications.approve', $application))->assertOk();
    expect($application->fresh()->status)->toBe(ApplicationStatus::PendingApproval);

    $this->actingAs($accounts)->postJson(route('applications.approve', $application))->assertOk();
    expect($application->fresh()->status)->toBe(ApplicationStatus::Approved);

    $this->actingAs($accounts)->postJson(route('applications.approve', $application))->assertForbidden();
});

test('the department manager step is skipped when no manager is assigned', function () {
    $type = customType(['requires_manager_approval' => true]);

    submitApplication($type)->assertOk();
    $application = Application::query()->with('approvals')->sole();

    expect($application->approvals->firstWhere('step', 1)->status->value)->toBe('skipped');
    $this->actingAs(userWithRoles('hr-manager'))->postJson(route('applications.approve', $application))->assertOk();
    expect($application->fresh()->status)->toBe(ApplicationStatus::Approved);
});

test('return for revision and resubmission start a new approval cycle', function () {
    $type = customType();
    $hr = userWithRoles('hr-manager');
    submitApplication($type)->assertOk();
    $application = Application::query()->sole();

    $this->actingAs($hr)->postJson(route('applications.return', $application), ['remarks' => 'Add dates'])->assertOk();
    expect($application->fresh()->status)->toBe(ApplicationStatus::ReturnedForRevision);
    $this->actingAs($hr)->postJson(route('applications.approve', $application))->assertForbidden();

    $this->actingAs($this->employee->user->fresh())->postJson(route('my.applications.resubmit', $application), ['subject' => 'Request v2', 'description' => 'With dates'])->assertOk();
    $application->refresh();
    expect($application->status)->toBe(ApplicationStatus::Submitted)
        ->and($application->cycle)->toBe(2)
        ->and($application->subject)->toBe('Request v2');

    $this->actingAs($hr)->postJson(route('applications.approve', $application))->assertOk();
    expect($application->fresh()->status)->toBe(ApplicationStatus::Approved)
        ->and($application->statusHistories()->pluck('event')->all())->toBe(['submitted', 'returned', 'resubmitted', 'approved']);
});

test('reviewers can mark under review, comment and complete; the employee is notified', function () {
    $type = customType();
    $hr = userWithRoles('hr-manager');
    submitApplication($type)->assertOk();
    $application = Application::query()->sole();

    $this->actingAs($hr)->postJson(route('applications.review', $application))->assertOk();
    $this->actingAs($hr)->postJson(route('applications.comment', $application), ['body' => 'Looking into it'])->assertOk();
    $this->actingAs($hr)->postJson(route('applications.approve', $application))->assertOk();
    $this->actingAs($hr)->postJson(route('applications.complete', $application))->assertOk();

    expect($application->fresh()->status)->toBe(ApplicationStatus::Completed)
        ->and($this->employee->user->notifications()->count())->toBeGreaterThanOrEqual(4)
        ->and($hr->notifications()->where('data', 'like', '%Approval requested%')->exists())->toBeTrue();
});

test('employees cannot approve their own application even with approval rights', function () {
    $hr = userWithRoles('hr-manager', true);
    $type = customType();

    submitApplication($type, [], $hr)->assertOk();

    $this->actingAs($hr)->postJson(route('applications.approve', Application::query()->sole()))->assertForbidden();
});

test('employees cannot view or act on other employees applications', function () {
    $type = customType();
    submitApplication($type, ['attachments' => [UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')]])->assertOk();
    $application = Application::query()->sole();
    $attachment = $application->attachments()->sole();
    $other = employeeWithAccount();

    $this->actingAs($other->user)->get(route('my.applications.show', $application))->assertForbidden();
    $this->actingAs($other->user)->get(route('my.applications.attachment', [$application, $attachment]))->assertForbidden();
    $this->actingAs($other->user)->get(route('applications.show', $application))->assertForbidden();
    $this->actingAs($other->user)->postJson(route('my.applications.cancel', $application))->assertForbidden();

    $this->actingAs($this->employee->user->fresh())->get(route('my.applications.attachment', [$application, $attachment]))->assertOk();
    $this->actingAs(userWithRoles('hr-manager'))->get(route('applications.attachment', [$application, $attachment]))->assertOk();
});

test('confidential grievances are hidden from department managers', function () {
    $type = ApplicationType::query()->where('code', 'grievance')->sole();
    $manager = userWithRoles('department-manager');
    $manager->managedDepartments()->attach($this->employee->department_id);

    submitApplication($type)->assertOk();
    $application = Application::query()->sole();

    expect($application->is_confidential)->toBeTrue();
    $this->actingAs($manager->fresh())->get(route('applications.show', $application))->assertForbidden();
    $this->actingAs($manager->fresh())->get(route('applications.index', ['view' => 'all']))->assertOk()->assertDontSee($application->tracking_number);
    $this->actingAs(userWithRoles('hr-manager'))->get(route('applications.show', $application))->assertOk();
});

test('approving a salary increment does not change the salary structure', function () {
    $type = ApplicationType::query()->where('code', 'salary_increment')->sole();
    submitApplication($type, ['fields' => ['requested_amount' => '5000', 'justification' => 'Market rate']])->assertOk();
    $application = Application::query()->sole();

    $this->actingAs(userWithRoles('hr-manager'))->postJson(route('applications.approve', $application))->assertOk();
    $this->actingAs(userWithRoles('accounts-manager'))->postJson(route('applications.approve', $application))->assertOk();

    expect($application->fresh()->status)->toBe(ApplicationStatus::Approved)
        ->and($this->employee->salaryStructures()->count())->toBe(0);
});

test('an approved remote work application creates an audited attendance exception', function () {
    $type = ApplicationType::query()->where('code', 'remote_work')->sole();
    submitApplication($type, ['fields' => ['start_date' => '2026-12-10', 'end_date' => '2026-12-11']])->assertOk();

    $this->actingAs(userWithRoles('hr-manager'))->postJson(route('applications.approve', Application::query()->sole()))->assertOk();

    $exception = AttendanceException::query()->sole();
    expect($exception->start_date->toDateString())->toBe('2026-12-10')
        ->and(AuditLog::query()->where('action', 'AttendanceException.created')->exists())->toBeTrue();
});

test('the employee can withdraw an open application but not a decided one', function () {
    $type = customType();
    submitApplication($type)->assertOk();
    $application = Application::query()->sole();

    $this->actingAs($this->employee->user->fresh())->postJson(route('my.applications.cancel', $application))->assertOk();
    expect($application->fresh()->status)->toBe(ApplicationStatus::Cancelled);
    $this->actingAs($this->employee->user->fresh())->postJson(route('my.applications.cancel', $application))->assertUnprocessable();
});
