<?php

declare(strict_types=1);

namespace App\Domain\Cart;

enum DeliveryMethod: string
{
    case Pickup = 'pickup';
    case Courier = 'courier';
    case Express = 'express';
}
