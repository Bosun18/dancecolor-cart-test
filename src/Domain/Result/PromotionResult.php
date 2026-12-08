<?php

declare(strict_types=1);

namespace App\Domain\Result;

final class PromotionResult
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $categoryId,
        public readonly int $percent,
        public readonly int $discount,
    ) {
    }
}
