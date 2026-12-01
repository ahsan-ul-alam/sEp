<?php

use App\Services\SettingsService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

if (! function_exists('setting')) {
    /**
     * Read a company setting (database value or configured default).
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingsService::class)->get($key, $default);
    }
}

if (! function_exists('money')) {
    /**
     * Format integer minor units for display.
     */
    function money(?int $minor): string
    {
        return Money::format($minor ?? 0);
    }
}

if (! function_exists('local_time')) {
    /**
     * Convert a stored (UTC) timestamp to the company timezone.
     */
    function local_time(?CarbonInterface $value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        return CarbonImmutable::instance($value)->setTimezone(app(SettingsService::class)->timezone());
    }
}

if (! function_exists('format_datetime')) {
    /**
     * Format a stored (UTC) timestamp in the company timezone and date format.
     */
    function format_datetime(?CarbonInterface $value, bool $withSeconds = false): string
    {
        $local = local_time($value);

        if ($local === null) {
            return '—';
        }

        return $local->format(app(SettingsService::class)->dateFormat().($withSeconds ? ' h:i:s A' : ' h:i A'));
    }
}

if (! function_exists('format_time')) {
    function format_time(?CarbonInterface $value): string
    {
        return local_time($value)?->format('h:i A') ?? '—';
    }
}

if (! function_exists('format_date')) {
    /**
     * Format a calendar date (stored without timezone) using the company date format.
     */
    function format_date(CarbonInterface|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $date = $value instanceof CarbonInterface ? $value : CarbonImmutable::parse($value);

        return $date->format(app(SettingsService::class)->dateFormat());
    }
}

if (! function_exists('format_minutes')) {
    /**
     * Render a minute count as "Xh Ym".
     */
    function format_minutes(?int $minutes): string
    {
        $minutes = (int) $minutes;

        return intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }
}

if (! function_exists('format_days')) {
    function format_days(string|float|int|null $days): string
    {
        $value = (float) $days;

        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }
}
