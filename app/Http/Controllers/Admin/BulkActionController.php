<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Support\BulkActions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Runs one bulk action over many records. Each record is processed independently in its own
 * transaction through the normal services; failures are reported per record, never silently.
 */
class BulkActionController extends Controller
{
    public const MAX_RECORDS = 500;

    public function __invoke(Request $request, string $resource, BulkActions $bulk, AuditLogService $audit): JsonResponse|RedirectResponse
    {
        $definition = $bulk->resource($resource);
        abort_if($definition === null, 404);

        $user = $request->user();
        abort_unless($user->can($definition['permission']), 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_RECORDS],
            'ids.*' => ['integer'],
            'action' => ['required', 'string', Rule::in(array_keys($definition['actions']))],
            'values' => ['nullable', 'array'],
        ]);

        $action = $definition['actions'][$data['action']];
        abort_if(isset($action['permission']) && ! $user->can($action['permission']), 403);
        abort_if(! empty($action['super_admin_only']) && ! $user->isSuperAdmin(), 403);

        $values = $this->validateInputs($request, $action);
        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $accessibleIds = $definition['query']($user)->whereKey($ids)->pluck((new ($definition['query']($user)->getModel()))->getQualifiedKeyName())->map(fn ($id) => (int) $id)->all();

        $done = [];
        $skipped = [];

        foreach (array_diff($ids, $accessibleIds) as $missingId) {
            $skipped[] = ['id' => $missingId, 'label' => '#'.$missingId, 'reason' => __('Not found or not accessible.')];
        }

        foreach ($accessibleIds as $id) {
            // Load each record on its own so services see fresh state and may lazy-load relations safely.
            $record = $definition['query']($user)->whereKey($id)->first();

            if ($record === null) {
                continue;
            }

            try {
                DB::transaction(fn () => $action['handle']($record, $values, $user));
                $done[] = $record->getKey();
            } catch (ValidationException $exception) {
                $skipped[] = ['id' => $record->getKey(), 'label' => $definition['label']($record), 'reason' => collect($exception->errors())->flatten()->first()];
            } catch (AuthorizationException|HttpException) {
                $skipped[] = ['id' => $record->getKey(), 'label' => $definition['label']($record), 'reason' => __('Not permitted.')];
            }
        }

        $audit->log("bulk.{$resource}.{$data['action']}", null, null, [
            'processed' => $done,
            'skipped' => array_column($skipped, 'id'),
            'values' => collect($values)->except(['remarks', 'reason'])->all(),
        ]);

        $message = __(':done processed, :skipped skipped.', ['done' => count($done), 'skipped' => count($skipped)]);

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'done' => count($done), 'skipped' => $skipped]);
        }

        return back()->with(count($done) ? 'success' : 'error', $message);
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>
     */
    private function validateInputs(Request $request, array $action): array
    {
        $rules = [];

        foreach ($action['inputs'] ?? [] as $input) {
            $required = ($input['required'] ?? true) ? 'required' : 'nullable';
            $key = 'values.'.$input['name'];

            $rules[$key] = match ($input['type']) {
                'select' => [$required, Rule::in(array_map('strval', array_keys(($input['options'])())))],
                'date' => [$required, 'date_format:Y-m-d'],
                'number' => [$required, 'numeric', 'between:-100000,100000'],
                default => [$required, 'string', 'max:1000'],
            };
        }

        $attributes = collect($action['inputs'] ?? [])->mapWithKeys(fn ($i) => ['values.'.$i['name'] => $i['label']])->all();

        return $rules === [] ? [] : ($request->validate($rules, [], $attributes)['values'] ?? []);
    }
}
