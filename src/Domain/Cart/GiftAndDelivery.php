<?php

declare(strict_types=1);

namespace App\Domain\Cart;

use App\Domain\Result\DeliveryResult;
use App\Domain\Result\GiftResult;
use App\Domain\Rules\Rules;

/**
 * Gift and delivery share one threshold on the goods total after all discounts.
 */
final class GiftAndDelivery
{
    public function gift(int $goodsTotal, Rules $rules): ?GiftResult
    {
        if ($goodsTotal < $rules->threshold) {
            return null;
        }

        return new GiftResult($rules->giftId, $rules->giftName, 1);
    }

    public function delivery(int $goodsTotal, DeliveryMethod $method, Rules $rules): DeliveryResult
    {
        $price = match ($method) {
            DeliveryMethod::Pickup => 0,
            DeliveryMethod::Courier => $goodsTotal >= $rules->threshold ? 0 : $rules->courierCost,
            DeliveryMethod::Express => $rules->expressCost,
        };

        return new DeliveryResult(
            method: $method,
            price: $price,
            free: $method !== DeliveryMethod::Express && $price === 0,
        );
    }
}
