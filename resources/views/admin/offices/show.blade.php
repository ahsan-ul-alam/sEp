<x-layouts.app :title="$office->name">
    <x-page-header :title="$office->name" :subtitle="$office->code" :back="route('offices.index')">
        @can('offices.manage')
            <x-modal :title="__('Edit office')" :trigger="__('Edit office')">
                @include('admin.offices._form', ['action' => route('offices.update', $office), 'method' => 'PUT'])
            </x-modal>
        @endcan
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div x-data="bulkSelect('{{ route('bulk.handle', 'office-networks') }}')">
            <x-bulk.bar resource="office-networks" />
            <x-card :title="__('Authorized networks')" :subtitle="__('Single IPs or CIDR ranges (IPv4 and IPv6). Attendance fails closed when no active network matches.')" :padding="false">
                @if ($office->networks->isEmpty())
                    <x-empty :title="__('No authorized networks')" :message="__('Attendance is blocked for this office until a network is added.')" icon="wifi" />
                @else
                    <div class="table-wrap"><table class="table">
                        <thead><tr><th class="w-8"><x-bulk.all /></th><th>{{ __('Name') }}</th><th>{{ __('IP / range') }}</th><th>{{ __('Status') }}</th><th class="hidden md:table-cell">{{ __('Last updated') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($office->networks as $network)
                                <tr>
                                    <td><x-bulk.check :id="$network->id" :label="$network->name" /></td>
                                    <td class="font-medium">{{ $network->name }}</td>
                                    <td class="font-mono text-xs">{{ $network->cidr }} <x-badge>IPv{{ $network->ip_version }}</x-badge></td>
                                    <td>@if ($network->is_active)<x-badge color="green">{{ __('Active') }}</x-badge>@else<x-badge>{{ __('Inactive') }}</x-badge>@endif</td>
                                    <td class="hidden text-xs md:table-cell">{{ format_datetime($network->updated_at) }}<span class="block muted">{{ __('by') }} {{ $network->updater?->name ?? $network->creator?->name ?? '—' }}</span></td>
                                    <td class="text-right whitespace-nowrap">
                                        @can('office_networks.manage')
                                            <x-modal :title="__('Edit network')" :trigger="__('Edit')" trigger-class="btn btn-ghost btn-sm" class="inline-block text-left">
                                                <x-ajax-form :action="route('offices.networks.update', [$office, $network])" method="PUT" class="space-y-4" :reload="true">
                                                    <x-input name="name" :label="__('Name')" :value="$network->name" required />
                                                    <x-input name="cidr" :label="__('IP address or CIDR range')" :value="$network->cidr" required />
                                                    <x-checkbox name="is_active" :label="__('Active')" :checked="$network->is_active" />
                                                    <div class="flex justify-end"><x-submit>{{ __('Save') }}</x-submit></div>
                                                </x-ajax-form>
                                            </x-modal>
                                            <x-ajax-form :action="route('offices.networks.destroy', [$office, $network])" method="DELETE" :confirm="__('Remove this authorized network? Employees on it will no longer be able to sign in.')" :danger="true" :reload="true" class="inline">
                                                <x-submit variant="ghost" class="btn-sm text-red-600">{{ __('Remove') }}</x-submit>
                                            </x-ajax-form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </x-card>
            </div>

            @can('office_networks.manage')
                <x-card :title="__('Add authorized network')">
                    <div x-data="{ detected: null, loading: false, async detect() {
                            this.loading = true;
                            const { ok, data } = await window.http('{{ route('offices.networks.current-ip', $office) }}');
                            this.loading = false;
                            if (ok) { this.detected = data; } else { $store.toasts.push(data.message, 'error'); }
                        } }">
                        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl border border-dashed border-slate-300 p-4 dark:border-slate-700">
                            <button type="button" class="btn btn-secondary" x-on:click="detect()" :disabled="loading"><x-icon name="wifi" class="size-4" />{{ __('Use Current Public IP') }}</button>
                            <p class="text-sm muted" x-show="!detected">{{ __('Detects the public IP the server sees for your current connection. Use it while connected to the office network.') }}</p>
                            <template x-if="detected">
                                <div class="text-sm">
                                    <p>{{ __('Server-detected IP:') }} <strong class="font-mono" x-text="detected.ip"></strong> <span class="muted">→</span> <span class="font-mono" x-text="detected.cidr"></span></p>
                                    <p class="text-xs text-amber-700 dark:text-amber-300" x-show="detected.private">{{ __('This is a private/reserved address. The app may be behind an untrusted proxy or accessed locally — check TRUSTED_PROXIES before saving.') }}</p>
                                    <p class="text-xs text-emerald-700" x-show="detected.already_authorized">{{ __('This IP is already authorized for this office.') }}</p>
                                    <button type="button" class="mt-2 btn btn-primary btn-sm" x-show="!detected.already_authorized"
                                        x-on:click="if (await $store.confirm.ask(`{{ __('Authorize') }} ${detected.cidr} {{ __('for') }} {{ $office->name }}? {{ __('Only confirm if you are connected to this office network right now.') }}`)) { document.getElementById('new_network_cidr').value = detected.cidr; const n = document.getElementById('new_network_name'); n.value ||= '{{ __('Office public IP') }}'; n.focus(); }">{{ __('Fill form with this IP') }}</button>
                                </div>
                            </template>
                        </div>
                        <x-ajax-form :action="route('offices.networks.store', $office)" class="grid gap-4 sm:grid-cols-3" :reload="true">
                            <x-input name="name" id="new_network_name" :label="__('Network name')" required />
                            <x-input name="cidr" id="new_network_cidr" :label="__('IP address or CIDR range')" required placeholder="203.0.113.10 or 203.0.113.0/28" class="sm:col-span-2" />
                            <div class="flex justify-end sm:col-span-3"><x-submit>{{ __('Add network') }}</x-submit></div>
                        </x-ajax-form>
                    </div>
                </x-card>
            @endcan
        </div>

        <div class="space-y-6">
            <x-card :title="__('Your connection')">
                <p class="text-sm">{{ __('Server-detected IP:') }} <span class="font-mono">{{ $detectedIp ?? '—' }}</span></p>
                <p class="mt-3 text-xs muted">{{ __('IP verification confirms that a request came through an authorized public IP. It does not prove physical presence and cannot read the Wi-Fi name (SSID). Shared IPs, CGNAT, VPNs and dynamic ISP addresses can affect accuracy — see README.') }}</p>
            </x-card>
            <x-card :title="__('Change history')">
                @forelse ($history as $log)
                    <div class="border-b border-slate-100 py-2 text-xs last:border-0 dark:border-slate-800">
                        <p class="font-medium">{{ \Illuminate\Support\Str::after($log->action, '.') }} — {{ $log->new_values['cidr'] ?? $log->old_values['cidr'] ?? '' }}</p>
                        @if (isset($log->old_values['cidr'], $log->new_values['cidr']))<p class="muted">{{ $log->old_values['cidr'] }} → {{ $log->new_values['cidr'] }}</p>@endif
                        <p class="muted">{{ $log->user?->name ?? __('System') }} · {{ format_datetime($log->created_at) }}</p>
                    </div>
                @empty
                    <p class="text-sm muted">{{ __('No changes recorded.') }}</p>
                @endforelse
            </x-card>
        </div>
    </div>
</x-layouts.app>
