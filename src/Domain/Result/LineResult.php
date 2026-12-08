<?php

declare(strict_types=1);

namespace App\Domain\Result;

final class LineResult
{
    public function __construct(
        public readonly string $productId,
        public readonly string $name,
        public readonly int $quantity,
        public readonly int $unitPrice,
        public readonly int $baseAmount,
        public readonly int $buyerDiscount,
        public readonly ?PromotionResult $promotion,
        public readonly int $promoCodeDiscount,
        public readonly int $amount,
        public readonly string $legalEntityId,
    ) {
    }
}
