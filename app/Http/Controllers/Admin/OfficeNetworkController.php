<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Office;
use App\Models\OfficeNetwork;
use App\Rules\IpOrCidr;
use App\Services\OfficeNetworkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Authorized office networks. Every change is audited through the Auditable trait.
 */
class OfficeNetworkController extends Controller
{
    public function __construct(private OfficeNetworkService $networks) {}

    /**
     * The server-detected public IP of the administrator's current request (trusted resolution only).
     */
    public function currentIp(Request $request, Office $office): JsonResponse
    {
        $ip = $request->ip();
        $normalized = $ip ? $this->networks->normalize($ip) : null;

        return response()->json([
            'ip' => $ip,
            'cidr' => $normalized['cidr'] ?? null,
            'version' => $normalized['version'] ?? null,
            'already_authorized' => $normalized && $office->networks()->where('cidr', $normalized['cidr'])->exists(),
            'private' => $ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false,
        ]);
    }

    public function store(Request $request, Office $office): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'cidr' => ['required', 'string', 'max:64', new IpOrCidr],
            'confirm_detected' => ['nullable', 'boolean'],
        ]);

        $normalized = $this->networks->normalize($data['cidr']);
        $this->assertUnique($office, $normalized['cidr']);

        $office->networks()->create([
            'name' => $data['name'],
            'cidr' => $normalized['cidr'],
            'ip_version' => $normalized['version'],
            'is_active' => true,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        return $this->respond($request, __('Authorized network :cidr added.', ['cidr' => $normalized['cidr']]), route('offices.show', $office));
    }

    public function update(Request $request, Office $office, OfficeNetwork $network): JsonResponse|RedirectResponse
    {
        abort_unless($network->office_id === $office->id, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'cidr' => ['required', 'string', 'max:64', new IpOrCidr],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $normalized = $this->networks->normalize($data['cidr']);
        $this->assertUnique($office, $normalized['cidr'], $network->id);

        $network->update([
            'name' => $data['name'],
            'cidr' => $normalized['cidr'],
            'ip_version' => $normalized['version'],
            'is_active' => $request->boolean('is_active'),
            'updated_by' => $request->user()->id,
        ]);

        return $this->respond($request, __('Network updated.'), route('offices.show', $office));
    }

    public function destroy(Request $request, Office $office, OfficeNetwork $network): JsonResponse|RedirectResponse
    {
        abort_unless($network->office_id === $office->id, 404);

        $network->delete();

        return $this->respond($request, __('Network removed.'), route('offices.show', $office));
    }

    private function assertUnique(Office $office, string $cidr, ?int $ignoreId = null): void
    {
        $exists = $office->networks()->where('cidr', $cidr)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists();

        if ($exists) {
            throw ValidationException::withMessages(['cidr' => __('This network is already authorized for this office.')]);
        }
    }
}
