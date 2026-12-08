<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

final class PromoCode
{
    public function __construct(
        public readonly string $code,
        public readonly int $percent,
        public readonly string $validFrom,
        public readonly string $validTo,
        public readonly int $minTotal,
    ) {
    }

    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    public function isValidOn(string $date): bool
    {
        return $this->validFrom <= $date && $date <= $this->validTo;
    }
}
