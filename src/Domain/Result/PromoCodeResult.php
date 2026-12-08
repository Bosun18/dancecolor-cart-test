<?php

declare(strict_types=1);

namespace App\Domain\Result;

final class PromoCodeResult
{
    public function __construct(
        public readonly string $code,
        public readonly int $percent,
        public readonly int $discount,
    ) {
    }
}
