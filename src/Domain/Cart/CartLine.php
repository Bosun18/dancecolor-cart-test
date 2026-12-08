<?php

declare(strict_types=1);

namespace App\Domain\Cart;

use InvalidArgumentException;

final class CartLine
{
    public function __construct(
        public readonly string $productId,
        public readonly int $quantity,
    ) {
        if ($productId === '') {
            throw new InvalidArgumentException('Cart line product id must not be empty');
        }

        if ($quantity < 1) {
            throw new InvalidArgumentException('Cart line quantity must be at least 1');
        }
    }
}
