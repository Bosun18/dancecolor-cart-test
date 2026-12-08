<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use RuntimeException;

final class UnknownProductException extends RuntimeException
{
    /**
     * @param list<string> $productIds
     */
    public function __construct(public readonly array $productIds)
    {
        parent::__construct(sprintf('Unknown products: %s', implode(', ', $productIds)));
    }
}
