<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['application_id', 'application_type_field_id', 'path', 'original_name', 'mime_type', 'size', 'uploaded_by'])]
class ApplicationAttachment extends Model
{
    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<ApplicationTypeField, $this>
     */
    public function field(): BelongsTo
    {
        return $this->belongsTo(ApplicationTypeField::class, 'application_type_field_id');
    }
}
