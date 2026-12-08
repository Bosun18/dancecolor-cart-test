<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/**
 * Percentage discount of a category for an inclusive date range.
 */
final class CategoryPromotion
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $categoryId,
        public readonly int $percent,
        public readonly string $validFrom,
        public readonly string $validTo,
    ) {
    }
}
