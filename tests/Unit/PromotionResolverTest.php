<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Catalog\Category;
use App\Domain\Catalog\CategoryPromotion;
use App\Domain\Catalog\CategoryTree;
use App\Domain\Catalog\Product;
use App\Domain\Catalog\PromotionResolver;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class PromotionResolverTest extends TestCase
{
    public function testPicksPromotionOfProductCategory(): void
    {
        $promotion = $this->resolver()->resolve($this->product(['cat-a']), $this->now());

        self::assertNotNull($promotion);
        self::assertSame('promo-a', $promotion->id);
        self::assertSame('Акция promo-a', $promotion->name);
        self::assertSame(10, $promotion->percent);
    }

    public function testPicksMaxPercentAcrossCategories(): void
    {
        $promotion = $this->resolver()->resolve($this->product(['cat-a', 'cat-b']), $this->now());

        self::assertNotNull($promotion);
        self::assertSame('promo-b', $promotion->id);
        self::assertSame(15, $promotion->percent);
    }

    public function testTieBreakUsesNaturalCategoryIdOrder(): void
    {
        $promotion = $this->resolver()->resolve($this->product(['cat-10', 'cat-9']), $this->now());

        self::assertNotNull($promotion);
        self::assertSame('cat-9', $promotion->categoryId);
    }

    public function testHiddenCategoryPromotionIsIgnored(): void
    {
        self::assertNull($this->resolver()->resolve($this->product(['cat-hidden-root']), $this->now()));
    }

    public function testVisibleAncestorPromotionAppliesToHiddenDescendant(): void
    {
        $promotion = $this->resolver()->resolve($this->product(['cat-hidden-child']), $this->now());

        self::assertNotNull($promotion);
        self::assertSame('promo-root', $promotion->id);
        self::assertSame(5, $promotion->percent);
    }

    public function testHiddenParentPromotionIsIgnoredForVisibleChild(): void
    {
        $promotion = $this->resolver()->resolve($this->product(['cat-visible-child']), $this->now());

        self::assertNotNull($promotion);
        self::assertSame('promo-visible-child', $promotion->id);
        self::assertSame(15, $promotion->percent);
    }

    public function testDatesAreInclusiveInMoscow(): void
    {
        $resolver = $this->resolver([$this->promotion('promo-a', 'cat-a', 10)]);
        $product = $this->product(['cat-a']);

        self::assertSame('promo-a', $resolver->resolve($product, $this->at('2025-01-01 00:00:00'))?->id);
        self::assertSame('promo-a', $resolver->resolve($product, $this->at('2027-12-31 23:59:59'))?->id);
        self::assertNull($resolver->resolve($product, $this->at('2024-12-31 23:59:59')));
        self::assertNull($resolver->resolve($product, $this->at('2028-01-01 00:00:00')));
    }

    public function testMoscowDateIsUsedForUtcInput(): void
    {
        $resolver = $this->resolver([$this->promotion('promo-a', 'cat-a', 10)]);
        $product = $this->product(['cat-a']);

        // 2027-12-31 22:00 UTC is already 2028-01-01 in Moscow.
        $now = new DateTimeImmutable('2027-12-31 22:00:00', new DateTimeZone('UTC'));

        self::assertNull($resolver->resolve($product, $now));
    }

    private function resolver(?array $promotions = null): PromotionResolver
    {
        return new PromotionResolver(
            CategoryTree::fromCategories([
                'cat-root' => new Category('cat-root', 'Корень', null, false),
                'cat-hidden-parent' => new Category('cat-hidden-parent', 'Скрытый родитель', 'cat-root', true),
                'cat-visible-child' => new Category('cat-visible-child', 'Видимый потомок', 'cat-hidden-parent', false),
                'cat-hidden-child' => new Category('cat-hidden-child', 'Скрытый потомок', 'cat-root', true),
                'cat-hidden-root' => new Category('cat-hidden-root', 'Скрытый корень', null, true),
                'cat-a' => new Category('cat-a', 'A', null, false),
                'cat-b' => new Category('cat-b', 'B', null, false),
                'cat-9' => new Category('cat-9', 'Девять', null, false),
                'cat-10' => new Category('cat-10', 'Десять', null, false),
            ]),
            $promotions ?? [
                $this->promotion('promo-root', 'cat-root', 5),
                $this->promotion('promo-hidden-parent', 'cat-hidden-parent', 20),
                $this->promotion('promo-visible-child', 'cat-visible-child', 15),
                $this->promotion('promo-hidden-child', 'cat-hidden-child', 20),
                $this->promotion('promo-hidden-root', 'cat-hidden-root', 20),
                $this->promotion('promo-a', 'cat-a', 10),
                $this->promotion('promo-b', 'cat-b', 15),
                $this->promotion('promo-9', 'cat-9', 10),
                $this->promotion('promo-10', 'cat-10', 10),
            ],
        );
    }

    private function promotion(
        string $id,
        string $categoryId,
        int $percent,
        string $from = '2025-01-01',
        string $to = '2027-12-31',
    ): CategoryPromotion {
        return new CategoryPromotion($id, 'Акция ' . $id, $categoryId, $percent, $from, $to);
    }

    /**
     * @param list<string> $categoryIds
     */
    private function product(array $categoryIds): Product
    {
        return new Product('p-1', 'Товар', 100, $categoryIds, 'le-1');
    }

    private function now(): DateTimeImmutable
    {
        return $this->at('2026-06-01 12:00:00');
    }

    private function at(string $dateTime): DateTimeImmutable
    {
        return new DateTimeImmutable($dateTime, new DateTimeZone('Europe/Moscow'));
    }
}
