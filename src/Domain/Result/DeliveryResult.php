<?php

declare(strict_types=1);

namespace App\Domain\Result;

use App\Domain\Cart\DeliveryMethod;

final class DeliveryResult
{
    public function __construct(
        public readonly DeliveryMethod $method,
        public readonly int $price,
        public readonly bool $free,
    ) {
    }
}
