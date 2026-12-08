<?php

declare(strict_types=1);

namespace App\Domain\Result;

final class GiftResult
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly int $quantity,
    ) {
    }
}
