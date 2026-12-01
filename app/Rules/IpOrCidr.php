<?php

namespace App\Rules;

use App\Services\OfficeNetworkService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates a single IPv4/IPv6 address or a CIDR range with a sensible prefix length.
 */
class IpOrCidr implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || app(OfficeNetworkService::class)->normalize($value) === null) {
            $fail(__('The :attribute must be a valid IPv4/IPv6 address or CIDR range (IPv4 prefix /8–/32, IPv6 prefix /16–/128).'));
        }
    }
}
