<?php
declare(strict_types=1);

namespace Core;

/**
 * Centralises the UTC/local time boundary.
 *
 * Everything persisted in SQLite is UTC. PHP's default timezone (configured in
 * modoconfig.php) is only used to interpret and render form values.
 */
final class Time
{
    public static function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /** Converts a datetime-local form value (site timezone) to a UTC DB value. */
    public static function localInputToUtc(?string $input): ?string
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }

        $timestamp = strtotime($input);
        return $timestamp === false ? null : gmdate('Y-m-d H:i:s', $timestamp);
    }

    /**
     * Converts an API datetime to UTC. Values with an explicit offset or "Z"
     * are respected; values without one are treated as UTC, which keeps the
     * API stable across servers with different timezones.
     */
    public static function apiInputToUtc(?string $input): ?string
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }

        if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $input) !== 1) {
            $input .= ' UTC';
        }

        $timestamp = strtotime($input);
        return $timestamp === false ? null : gmdate('Y-m-d H:i:s', $timestamp);
    }

    /** Renders a stored UTC value in the site timezone. */
    public static function utcToLocal(?string $utc, string $format = 'Y-m-d H:i:s'): string
    {
        $utc = trim((string) $utc);
        if ($utc === '') {
            return '';
        }

        $timestamp = strtotime($utc . ' UTC');
        return $timestamp === false ? '' : date($format, $timestamp);
    }

    /** Value for an <input type="datetime-local"> bound to a UTC DB column. */
    public static function utcToLocalInput(?string $utc): string
    {
        return self::utcToLocal($utc, 'Y-m-d\TH:i');
    }

    /** Converts an existing local DB value to UTC (used once by the migration). */
    public static function localDbValueToUtc(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            $date = new \DateTime($value, new \DateTimeZone(date_default_timezone_get()));
            $date->setTimezone(new \DateTimeZone('UTC'));
            return $date->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
