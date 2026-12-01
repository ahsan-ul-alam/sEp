<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\HolidayType;
use Carbon\CarbonInterface;
use Database\Factories\HolidayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'start_date', 'end_date', 'type', 'office_id', 'description'])]
class Holiday extends Model
{
    /** @use HasFactory<HolidayFactory> */
    use Auditable, HasFactory;

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'type' => HolidayType::class,
        ];
    }

    /**
     * Holidays applicable to an office (company-wide holidays have no office).
     *
     * @param  Builder<Holiday>  $query
     */
    #[Scope]
    protected function forOffice(Builder $query, ?int $officeId): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('office_id')->when($officeId, fn (Builder $q) => $q->orWhere('office_id', $officeId)));
    }

    /**
     * @param  Builder<Holiday>  $query
     */
    #[Scope]
    protected function overlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): void
    {
        $query->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $start->toDateString());
    }

    /**
     * @return BelongsTo<Office, $this>
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function durationDays(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }
}
