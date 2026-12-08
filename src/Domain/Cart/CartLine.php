<?php

declare(strict_types=1);

namespace App\Domain\Cart;

final class CartLine
{
    public function __construct(
        public readonly string $productId,
        public readonly int $quantity,
    ) {
    }
}
