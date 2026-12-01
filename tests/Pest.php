<?php

use App\Models\Employee;
use App\Models\Office;
use App\Models\OfficeNetwork;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

const OFFICE_IP = '203.0.113.10';

/**
 * Create an employee with a login account, assigned to an office with an authorized network.
 *
 * @param  array<string, mixed>  $attributes
 */
function employeeWithAccount(array $attributes = [], ?string $officeCidr = '203.0.113.10/32'): Employee
{
    $office = $attributes['office_id'] ?? null ? Office::query()->find($attributes['office_id']) : Office::factory()->create();

    if ($officeCidr !== null && ! $office->networks()->where('cidr', $officeCidr)->exists()) {
        OfficeNetwork::factory()->for($office)->create([
            'cidr' => $officeCidr,
            'ip_version' => str_contains($officeCidr, ':') ? 6 : 4,
        ]);
    }

    return Employee::factory()->withUser()->create(array_merge(['office_id' => $office->id], $attributes))->load('user');
}

/**
 * Create a user holding the given role slugs (no employee profile unless requested).
 *
 * @param  array<int, string>|string  $roles
 */
function userWithRoles(array|string $roles, bool $withEmployee = false, array $employeeAttributes = []): User
{
    $user = $withEmployee ? employeeWithAccount($employeeAttributes)->user : User::factory()->create();
    $user->roles()->syncWithoutDetaching(Role::query()->whereIn('slug', (array) $roles)->pluck('id'));
    $user->flushAuthorizationCache();

    return $user->fresh();
}

/**
 * Freeze time at a company-local (Asia/Dhaka) wall-clock moment.
 */
function travelToLocal(string $localDateTime): void
{
    test()->travelTo(CarbonImmutable::parse($localDateTime, 'Asia/Dhaka'));
}
