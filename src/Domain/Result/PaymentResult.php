<?php

declare(strict_types=1);

namespace App\Domain\Result;

final class PaymentResult
{
    public function __construct(
        public readonly string $legalEntityId,
        public readonly string $legalEntityName,
        public readonly int $amount,
    ) {
    }
}
