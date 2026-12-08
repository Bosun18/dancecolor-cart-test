<?php

declare(strict_types=1);

namespace App\Domain\Result;

final class CalculationResult
{
    /**
     * @param list<LineResult> $lines
     * @param list<PaymentResult> $payments
     */
    public function __construct(
        public readonly array $lines,
        public readonly int $subtotal,
        public readonly int $discountTotal,
        public readonly int $goodsTotal,
        public readonly ?PromoCodeResult $promoCode,
        public readonly ?GiftResult $gift,
        public readonly DeliveryResult $delivery,
        public readonly int $total,
        public readonly array $payments,
    ) {
    }
}
