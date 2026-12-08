<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;

/**
 * Integer ruble arithmetic. There is no float anywhere in the domain.
 */
final class Money
{
    /**
     * Percent of the amount rounded half up: 10 at 5% gives 1, 9 at 5% gives 0.
     */
    public static function applyPercent(int $amount, int $percent): int
    {
        if ($amount < 0) {
            throw new InvalidArgumentException('Amount must not be negative');
        }

        if ($percent < 0 || $percent > 100) {
            throw new InvalidArgumentException('Percent must be between 0 and 100');
        }

        return intdiv($amount * $percent + 50, 100);
    }
}
