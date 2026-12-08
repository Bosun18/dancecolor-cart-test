<?php

declare(strict_types=1);

namespace App\Domain\Cart;

final class Customer
{
    public function __construct(public readonly bool $registered)
    {
    }
}
