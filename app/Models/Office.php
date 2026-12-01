<?php

namespace App\Models;

use App\Concerns\Auditable;
use Database\Factories\OfficeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'address', 'phone', 'is_active'])]
class Office extends Model
{
    /** @use HasFactory<OfficeFactory> */
    use Auditable, HasFactory;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return HasMany<OfficeNetwork, $this>
     */
    public function networks(): HasMany
    {
        return $this->hasMany(OfficeNetwork::class);
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}
