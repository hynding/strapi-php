<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Validation;

use Strapi\Plugin\Releases\Constants;
use Strapi\Utils\Errors\ValidationError;

/** Reads and checks the fields of a request body, failing with a located ValidationError. */
final class Values
{
    /** @param array<string, mixed> $input */
    public static function name(array $input): string
    {
        $name = $input['name'] ?? null;
        if (!is_string($name) || trim($name) === '') {
            throw self::invalid('name', 'name is a required field');
        }
        if (mb_strlen($name) > 255) {
            throw self::invalid('name', 'name must be at most 255 characters');
        }

        return trim($name);
    }

    /** @param array<string, mixed> $input */
    public static function timezone(array $input, string $field = 'timezone'): ?string
    {
        $timezone = $input[$field] ?? null;
        if ($timezone === null || $timezone === '') {
            return null;
        }
        if (!is_string($timezone) || !self::isTimezone($timezone)) {
            throw self::invalid($field, "{$field} must be an IANA time zone, such as Europe/Paris");
        }

        return $timezone;
    }

    /**
     * A current IANA name, or an older one that is still an alias (`Asia/Calcutta`, `Europe/Kiev`):
     * browsers report and list some zones by those. The older list also holds a few entries that
     * are no zone to a browser (`localtime`, `Factory`), none of them written `Area/Place`.
     */
    private static function isTimezone(string $name): bool
    {
        return in_array($name, \DateTimeZone::listIdentifiers(), true)
            || (str_contains($name, '/') && in_array($name, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true));
    }

    /**
     * A future instant, stored in UTC as Strapi stores datetimes (`2026-12-24T09:00:00.000Z`).
     *
     * @param array<string, mixed> $input
     */
    public static function scheduledAt(array $input, \DateTimeImmutable $now): ?string
    {
        $value = $input['scheduledAt'] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        $instant = is_string($value) ? self::parseInstant($value) : null;
        if ($instant === null) {
            throw self::invalid('scheduledAt', 'scheduledAt must be a date and time, such as 2026-12-24T09:00:00.000Z');
        }
        if ($instant <= $now) {
            throw self::invalid('scheduledAt', 'scheduledAt must be in the future');
        }

        return $instant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /** @param array<string, mixed> $input */
    public static function mode(array $input): string
    {
        $mode = $input['mode'] ?? Constants::MODE_ALL_REQUIRED;
        if (!is_string($mode) || !in_array($mode, Constants::MODES, true)) {
            throw self::invalid('mode', 'mode must be one of: ' . implode(', ', Constants::MODES));
        }

        return $mode;
    }

    /** @param array<string, mixed> $input */
    public static function action(array $input, string $path = 'action'): string
    {
        $action = $input['action'] ?? null;
        if (!is_string($action) || !in_array($action, Constants::ACTIONS, true)) {
            throw self::invalid($path, 'action must be one of: ' . implode(', ', Constants::ACTIONS));
        }

        return $action;
    }

    /** @param array<string, mixed> $input */
    public static function requiredString(array $input, string $field, string $path): string
    {
        $value = $input[$field] ?? null;
        if (!is_string($value) || $value === '') {
            throw self::invalid($path, "{$field} is a required field");
        }

        return $value;
    }

    private static function parseInstant(string $value): ?\DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})$/', $value) !== 1) {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    public static function invalid(string $path, string $message): ValidationError
    {
        return new ValidationError($message, ['errors' => [[
            'path' => explode('.', $path),
            'message' => $message,
            'name' => 'ValidationError',
        ]]]);
    }
}
