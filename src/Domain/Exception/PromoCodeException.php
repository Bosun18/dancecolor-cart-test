<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use RuntimeException;

final class PromoCodeException extends RuntimeException
{
    public const REASON_NOT_FOUND = 'not_found';
    public const REASON_NOT_STARTED = 'not_started';
    public const REASON_EXPIRED = 'expired';
    public const REASON_MIN_AMOUNT = 'min_amount';

    /**
     * @param array<string, mixed> $details
     */
    private function __construct(
        public readonly string $reason,
        public readonly array $details,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self(self::REASON_NOT_FOUND, ['reason' => self::REASON_NOT_FOUND], 'Promo code not found');
    }

    public static function notStarted(): self
    {
        return new self(self::REASON_NOT_STARTED, ['reason' => self::REASON_NOT_STARTED], 'Promo code is not active yet');
    }

    public static function expired(): self
    {
        return new self(self::REASON_EXPIRED, ['reason' => self::REASON_EXPIRED], 'Promo code expired');
    }

    public static function minAmount(int $minTotal, int $goodsTotal): self
    {
        return new self(
            self::REASON_MIN_AMOUNT,
            [
                'reason' => self::REASON_MIN_AMOUNT,
                'min_total' => $minTotal,
                'goods_total' => $goodsTotal,
            ],
            sprintf('Promo code requires at least %d, the cart has %d', $minTotal, $goodsTotal),
        );
    }
}
