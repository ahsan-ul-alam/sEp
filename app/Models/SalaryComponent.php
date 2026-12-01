<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\CalculationType;
use App\Enums\ComponentType;
use Database\Factories\SalaryComponentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'name', 'code', 'type', 'calculation_type', 'default_amount', 'default_percentage_bps', 'is_recurring',
    'is_prorated', 'is_system', 'is_active',
])]
class SalaryComponent extends Model
{
    /** @use HasFactory<SalaryComponentFactory> */
    use Auditable, HasFactory;

    protected function casts(): array
    {
        return [
            'type' => ComponentType::class,
            'calculation_type' => CalculationType::class,
            'default_amount' => 'integer',
            'default_percentage_bps' => 'integer',
            'is_recurring' => 'boolean',
            'is_prorated' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
