<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Database-backed company settings with config defaults.
 */
class SettingsService
{
    private const CACHE_KEY = 'hr.settings';

    /**
     * @var array<string, mixed>|null
     */
    private ?array $loaded = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        $stored = Cache::rememberForever(self::CACHE_KEY, function (): array {
            return Setting::query()->pluck('value', 'key')->all();
        });

        return $this->loaded = array_merge(config('hr.defaults', []), $stored);
    }

    /**
     * Persist the given settings and return the previous values of changed keys.
     *
     * @param  array<string, mixed>  $values
     * @return array{old: array<string, mixed>, new: array<string, mixed>}
     */
    public function set(array $values): array
    {
        $current = $this->all();
        $old = [];
        $new = [];

        DB::transaction(function () use ($values, $current, &$old, &$new): void {
            foreach ($values as $key => $value) {
                if (($current[$key] ?? null) === $value) {
                    continue;
                }

                $old[$key] = $current[$key] ?? null;
                $new[$key] = $value;

                Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        });

        $this->flush();

        return ['old' => $old, 'new' => $new];
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->loaded = null;
    }

    public function timezone(): string
    {
        return (string) $this->get('company.timezone', 'Asia/Dhaka');
    }

    /**
     * Current time in the company timezone.
     */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now()->setTimezone($this->timezone());
    }

    /**
     * Today's date (Y-m-d) in the company timezone.
     */
    public function today(): CarbonImmutable
    {
        return $this->now()->startOfDay();
    }

    public function dateFormat(): string
    {
        return (string) $this->get('company.date_format', 'd-m-Y');
    }
}
