<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidCatalogException;

/**
 * Calendar date in Y-m-d form, used by promotions and promo codes.
 */
final class Date
{
    public static function require(mixed $value, string $field): string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new InvalidCatalogException(sprintf('%s must be a date in Y-m-d format', $field));
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));
        if (!checkdate($month, $day, $year)) {
            throw new InvalidCatalogException(sprintf('%s is not a valid date', $field));
        }

        return $value;
    }
}
