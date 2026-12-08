<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Picks the single best promotion for a product: active on the Moscow date,
 * owned by a visible category in the product's ancestor chain, maximum percent,
 * tie-break by the natural order of category ids.
 */
final class PromotionResolver
{
    private const TIMEZONE = 'Europe/Moscow';

    /**
     * @param list<CategoryPromotion> $promotions
     */
    public function __construct(
        private readonly CategoryTree $tree,
        private readonly array $promotions,
    ) {
    }

    public function resolve(Product $product, DateTimeImmutable $now): ?CategoryPromotion
    {
        $today = $now->setTimezone(new DateTimeZone(self::TIMEZONE))->format('Y-m-d');
        $best = null;

        foreach ($product->categoryIds as $productCategoryId) {
            foreach ($this->tree->chain($productCategoryId) as $categoryId) {
                if ($this->tree->isHidden($categoryId)) {
                    continue;
                }

                foreach ($this->promotions as $promotion) {
                    if ($promotion->categoryId !== $categoryId || !$this->isActive($promotion, $today)) {
                        continue;
                    }

                    if ($best === null || $this->isBetter($promotion, $best)) {
                        $best = $promotion;
                    }
                }
            }
        }

        return $best;
    }

    private function isActive(CategoryPromotion $promotion, string $today): bool
    {
        return $promotion->validFrom <= $today && $today <= $promotion->validTo;
    }

    private function isBetter(CategoryPromotion $candidate, CategoryPromotion $current): bool
    {
        if ($candidate->percent !== $current->percent) {
            return $candidate->percent > $current->percent;
        }

        return strnatcmp($candidate->categoryId, $current->categoryId) < 0;
    }
}
