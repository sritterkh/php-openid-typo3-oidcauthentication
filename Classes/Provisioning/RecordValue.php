<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Provisioning;

/**
 * Typed access to database rows, whose values arrive as strings or integers depending on the driver.
 */
final class RecordValue
{
    private function __construct() {}

    /**
     * @param array<array-key, mixed> $row
     */
    public static function int(array $row, string $field): int
    {
        $value = $row[$field] ?? null;

        return \is_int($value) || (\is_string($value) && is_numeric($value)) ? (int) $value : 0;
    }
}
