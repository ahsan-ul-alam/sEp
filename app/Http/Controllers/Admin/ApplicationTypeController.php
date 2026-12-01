<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationHandler;
use App\Enums\CustomFieldType;
use App\Http\Controllers\Controller;
use App\Models\ApplicationType;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administrators create custom application types without code changes.
 * System types (bound to a business handler) keep their structured fields fixed.
 */
class ApplicationTypeController extends Controller
{
    public function index(): View
    {
        return view('admin.application-types.index', [
            'types' => ApplicationType::query()->with(['approverRole', 'finalApproverRole'])->withCount(['fields'])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.application-types.form', [
            'type' => new ApplicationType(['is_active' => true, 'requires_manager_approval' => true, 'handler' => ApplicationHandler::General]),
            'roles' => Role::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $this->validated($request);

        $type = DB::transaction(function () use ($data, $request): ApplicationType {
            $type = ApplicationType::query()->create($data['attributes'] + [
                'code' => Str::slug($data['attributes']['name'], '_').'_'.Str::lower(Str::random(4)),
                'handler' => ApplicationHandler::General,
                'is_system' => false,
            ]);
            $this->syncFields($type, $data['fields']);

            return $type;
        });

        return $this->respond($request, __('Application type created.'), route('application-types.edit', $type));
    }

    public function edit(ApplicationType $applicationType): View
    {
        return view('admin.application-types.form', [
            'type' => $applicationType->load('fields'),
            'roles' => Role::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, ApplicationType $applicationType): JsonResponse|RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($applicationType, $data): void {
            $applicationType->update($data['attributes']);

            if (! $applicationType->is_system) {
                $this->syncFields($applicationType, $data['fields']);
            }
        });

        return $this->respond($request, __('Application type updated. Existing applications keep their original approval flow.'), route('application-types.edit', $applicationType));
    }

    /**
     * @return array{attributes: array<string, mixed>, fields: array<int, array<string, mixed>>}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'approver_role_id' => ['nullable', 'integer', Rule::exists('roles', 'id')],
            'final_approver_role_id' => ['nullable', 'integer', Rule::exists('roles', 'id'), 'different:approver_role_id'],
            'fields' => ['nullable', 'array', 'max:20'],
            'fields.*.id' => ['nullable', 'integer'],
            'fields.*.label' => ['required', 'string', 'max:255'],
            'fields.*.type' => ['required', Rule::enum(CustomFieldType::class)],
            'fields.*.options' => ['nullable', 'string', 'max:1000', 'required_if:fields.*.type,select'],
            'fields.*.is_required' => ['nullable', 'boolean'],
        ]);

        return [
            'attributes' => [
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'approver_role_id' => $data['approver_role_id'] ?? null,
                'final_approver_role_id' => $data['final_approver_role_id'] ?? null,
                'requires_attachment' => $request->boolean('requires_attachment'),
                'requires_manager_approval' => $request->boolean('requires_manager_approval'),
                'is_confidential' => $request->boolean('is_confidential'),
                'is_active' => $request->boolean('is_active'),
            ],
            'fields' => array_values($data['fields'] ?? []),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     */
    private function syncFields(ApplicationType $type, array $fields): void
    {
        $keep = [];

        foreach ($fields as $index => $field) {
            $attributes = [
                'label' => $field['label'],
                'type' => $field['type'],
                'options' => $field['type'] === CustomFieldType::Select->value
                    ? array_values(array_filter(array_map('trim', explode(',', (string) ($field['options'] ?? '')))))
                    : null,
                'is_required' => (bool) ($field['is_required'] ?? false),
                'sort_order' => $index,
            ];

            $existing = ! empty($field['id']) ? $type->fields()->whereKey($field['id'])->first() : null;

            if ($existing) {
                $existing->update($attributes);
                $keep[] = $existing->id;

                continue;
            }

            $key = Str::slug($field['label'], '_') ?: 'field';
            $base = $key;
            $i = 2;

            while ($type->fields()->where('key', $key)->exists()) {
                $key = $base.'_'.$i++;
            }

            $keep[] = $type->fields()->create($attributes + ['key' => $key])->id;
        }

        $removed = $type->fields()->whereNotIn('id', $keep)->get();

        foreach ($removed as $field) {
            if (DB::table('application_field_values')->where('application_type_field_id', $field->id)->exists()) {
                throw ValidationException::withMessages(['fields' => __('The field ":label" has submitted values and cannot be removed.', ['label' => $field->label])]);
            }

            $field->delete();
        }
    }
}
