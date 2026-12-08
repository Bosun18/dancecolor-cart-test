<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Promotion\PromoCode;
use App\Domain\Promotion\PromoCodeRepository;

final class InMemoryPromoCodeRepository implements PromoCodeRepository
{
    /**
     * @param list<PromoCode> $codes
     */
    public function __construct(private readonly array $codes)
    {
    }

    public function find(string $code): ?PromoCode
    {
        $normalized = PromoCode::normalize($code);

        foreach ($this->codes as $promoCode) {
            if ($promoCode->code === $normalized) {
                return $promoCode;
            }
        }

        return null;
    }
}
