<?php

namespace App\Reports;

use App\Models\User;
use Closure;

/**
 * A report: metadata, the filters it accepts, its columns and a row generator.
 */
final class ReportDefinition
{
    /**
     * @param  array<int, string>  $filters  Supported filter keys.
     * @param  array<int, string>  $columns  Column headings.
     * @param  Closure(array<string, mixed>, User): iterable<int, array<int, mixed>>  $rows
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $group,
        public readonly string $permission,
        public readonly string $description,
        public readonly array $filters,
        public readonly array $columns,
        private readonly Closure $rows,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return iterable<int, array<int, mixed>>
     */
    public function rows(array $filters, User $user): iterable
    {
        return ($this->rows)($filters, $user);
    }
}
