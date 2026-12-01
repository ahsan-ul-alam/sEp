<?php

namespace App\Services;

use App\Enums\NetworkStatus;
use App\Models\Employee;
use App\Models\OfficeNetwork;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Server-side office network verification.
 *
 * The IP address used here must always come from Laravel's trusted request resolution
 * ($request->ip()), never from client-submitted data. A match only proves the request
 * egressed through an authorized public IP; it does not prove physical presence.
 */
class OfficeNetworkService
{
    /**
     * Validate and normalize a single IP or CIDR range.
     *
     * @return array{cidr: string, version: int}|null Null when the value is invalid.
     */
    public function normalize(string $value): ?array
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        [$address, $prefix] = array_pad(explode('/', $value, 2), 2, null);

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $version = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? 4 : 6;
        $maxPrefix = $version === 4 ? 32 : 128;

        if ($prefix === null) {
            $prefix = $maxPrefix;
        } elseif (! ctype_digit($prefix) || (int) $prefix > $maxPrefix || (int) $prefix < ($version === 4 ? 8 : 16)) {
            return null;
        }

        $packed = inet_pton($address);

        if ($packed === false) {
            return null;
        }

        $network = $this->applyMask($packed, (int) $prefix);

        return [
            'cidr' => inet_ntop($network).'/'.(int) $prefix,
            'version' => $version,
        ];
    }

    /**
     * Whether the IP falls inside the CIDR range (IPv4 and IPv6).
     */
    public function matches(?string $ip, string $cidr): bool
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return IpUtils::checkIp($ip, $cidr);
    }

    /**
     * Active networks of the employee's assigned (and active) office.
     *
     * @return Collection<int, OfficeNetwork>
     */
    public function networksFor(Employee $employee): Collection
    {
        if ($employee->office_id === null) {
            return collect();
        }

        $employee->loadMissing('office');

        if (! $employee->office?->is_active) {
            return collect();
        }

        return OfficeNetwork::query()
            ->where('office_id', $employee->office_id)
            ->where('is_active', true)
            ->get();
    }

    /**
     * Find the authorized network matching the request IP. Fails closed on missing/invalid configuration.
     */
    public function matchingNetwork(Employee $employee, ?string $ip): ?OfficeNetwork
    {
        foreach ($this->networksFor($employee) as $network) {
            if ($this->normalize($network->cidr) === null) {
                continue;
            }

            if ($this->matches($ip, $network->cidr)) {
                return $network;
            }
        }

        return null;
    }

    /**
     * @return array{status: NetworkStatus, network: OfficeNetwork|null}
     */
    public function verify(Employee $employee, ?string $ip): array
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return ['status' => NetworkStatus::Unverifiable, 'network' => null];
        }

        $networks = $this->networksFor($employee)->filter(fn (OfficeNetwork $n) => $this->normalize($n->cidr) !== null);

        if ($networks->isEmpty()) {
            return ['status' => NetworkStatus::Unverifiable, 'network' => null];
        }

        $match = $networks->first(fn (OfficeNetwork $n) => $this->matches($ip, $n->cidr));

        return [
            'status' => $match ? NetworkStatus::Authorized : NetworkStatus::Unauthorized,
            'network' => $match,
        ];
    }

    private function applyMask(string $packed, int $prefix): string
    {
        $bytes = strlen($packed);
        $result = '';

        for ($i = 0; $i < $bytes; $i++) {
            $bits = max(0, min(8, $prefix - $i * 8));
            $mask = $bits === 0 ? 0 : (0xFF << (8 - $bits)) & 0xFF;
            $result .= chr(ord($packed[$i]) & $mask);
        }

        return $result;
    }
}
