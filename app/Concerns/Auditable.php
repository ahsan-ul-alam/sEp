<?php

namespace App\Concerns;

use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Model;

/**
 * Automatically records create/update/delete events in the audit trail.
 *
 * Models may define `protected array $auditExclude` to omit attributes, and
 * `protected array $auditMask` to record only that a sensitive attribute changed.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            app(AuditLogService::class)->log(
                class_basename($model).'.created',
                $model,
                null,
                $model->auditableAttributes($model->getAttributes()),
            );
        });

        static::updated(function (Model $model): void {
            $changes = $model->auditableAttributes($model->getChanges());
            unset($changes['updated_at']);

            if ($changes === []) {
                return;
            }

            $old = array_intersect_key($model->auditableAttributes($model->getOriginal()), $changes);

            app(AuditLogService::class)->log(class_basename($model).'.updated', $model, $old, $changes);
        });

        static::deleted(function (Model $model): void {
            app(AuditLogService::class)->log(
                class_basename($model).'.deleted',
                $model,
                $model->auditableAttributes($model->getAttributes()),
                null,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function auditableAttributes(array $attributes): array
    {
        $exclude = array_merge(['password', 'remember_token', 'created_at'], $this->auditExclude ?? []);

        $attributes = array_diff_key($attributes, array_flip($exclude));

        foreach ($this->auditMask ?? [] as $masked) {
            if (array_key_exists($masked, $attributes)) {
                $attributes[$masked] = $attributes[$masked] === null ? null : '[changed]';
            }
        }

        foreach ($attributes as $key => $value) {
            if ($value instanceof \BackedEnum) {
                $attributes[$key] = $value->value;
            } elseif ($value instanceof \DateTimeInterface) {
                $attributes[$key] = $value->format('Y-m-d H:i:s');
            }
        }

        return $attributes;
    }
}
