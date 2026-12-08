<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

interface PromoCodeRepository
{
    public function find(string $code): ?PromoCode;
}
