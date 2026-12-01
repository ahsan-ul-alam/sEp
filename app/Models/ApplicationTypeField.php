<?php

namespace App\Models;

use App\Enums\CustomFieldType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['application_type_id', 'label', 'key', 'type', 'options', 'is_required', 'sort_order'])]
class ApplicationTypeField extends Model
{
    protected function casts(): array
    {
        return [
            'type' => CustomFieldType::class,
            'options' => 'array',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ApplicationType, $this>
     */
    public function applicationType(): BelongsTo
    {
        return $this->belongsTo(ApplicationType::class);
    }

    /**
     * Validation rules for this field's submitted value.
     *
     * @return array<int, mixed>
     */
    public function validationRules(): array
    {
        $rules = [$this->is_required ? 'required' : 'nullable'];

        return array_merge($rules, match ($this->type) {
            CustomFieldType::Text => ['string', 'max:255'],
            CustomFieldType::Textarea => ['string', 'max:5000'],
            CustomFieldType::Number => ['numeric', 'min:0', 'max:999999999'],
            CustomFieldType::Date => ['date'],
            CustomFieldType::Select => ['string', 'in:'.implode(',', array_map(fn ($o) => str_replace(',', '', (string) $o), $this->options ?? []))],
            CustomFieldType::File => ['file', 'max:'.config('hr.uploads.max_kb'), 'mimes:'.config('hr.uploads.document_mimes')],
        });
    }
}
