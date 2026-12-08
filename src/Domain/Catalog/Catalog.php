<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Exception\InvalidCatalogException;
use App\Domain\Rules\Rules;

/**
 * Validated product catalog: categories, products and category promotions.
 */
final class Catalog
{
    /**
     * @param array<string, Product> $products
     * @param array<string, Category> $categories
     * @param list<CategoryPromotion> $promotions
     */
    private function __construct(
        private readonly array $products,
        private readonly array $categories,
        private readonly array $promotions,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, Rules $rules): self
    {
        $categories = self::buildCategories($data['categories'] ?? null);
        self::assertParentsExist($categories);
        self::assertNoCycles($categories);

        $products = self::buildProducts($data['products'] ?? null, $categories, $rules);
        $promotions = self::buildPromotions($data['promotions'] ?? [], $categories);

        if (isset($products[$rules->giftId])) {
            throw new InvalidCatalogException(
                sprintf('Gift "%s" must not be one of the catalog products', $rules->giftId),
            );
        }

        return new self($products, $categories, $promotions);
    }

    /**
     * @return array<string, Product>
     */
    public function products(): array
    {
        return $this->products;
    }

    /**
     * @return array<string, Category>
     */
    public function categories(): array
    {
        return $this->categories;
    }

    /**
     * @return list<CategoryPromotion>
     */
    public function promotions(): array
    {
        return $this->promotions;
    }

    public function hasProduct(string $id): bool
    {
        return isset($this->products[$id]);
    }

    public function product(string $id): ?Product
    {
        return $this->products[$id] ?? null;
    }

    public function category(string $id): ?Category
    {
        return $this->categories[$id] ?? null;
    }

    /**
     * @return array<string, Category>
     */
    private static function buildCategories(mixed $rows): array
    {
        $rows = self::requireList($rows, 'catalog.categories');
        $categories = [];

        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                throw new InvalidCatalogException(sprintf('catalog.categories[%d] must be an object', $index));
            }

            $id = self::requireString($row['id'] ?? null, sprintf('catalog.categories[%d].id', $index));
            $name = self::requireString($row['name'] ?? null, sprintf('catalog.categories[%d].name', $index));

            $parentId = $row['parent_id'] ?? null;
            if ($parentId !== null) {
                $parentId = self::requireString($parentId, sprintf('catalog.categories[%d].parent_id', $index));
            }

            $hidden = $row['hidden'] ?? null;
            if (!is_bool($hidden)) {
                throw new InvalidCatalogException(sprintf('catalog.categories[%d].hidden must be a boolean', $index));
            }

            if (isset($categories[$id])) {
                throw new InvalidCatalogException(sprintf('Duplicate category id "%s"', $id));
            }

            $categories[$id] = new Category($id, $name, $parentId, $hidden);
        }

        return $categories;
    }

    /**
     * @param array<string, Category> $categories
     */
    private static function assertParentsExist(array $categories): void
    {
        foreach ($categories as $category) {
            if ($category->parentId !== null && !isset($categories[$category->parentId])) {
                throw new InvalidCatalogException(
                    sprintf('Category "%s" references unknown parent "%s"', $category->id, $category->parentId),
                );
            }
        }
    }

    /**
     * @param array<string, Category> $categories
     */
    private static function assertNoCycles(array $categories): void
    {
        foreach ($categories as $id => $category) {
            $seen = [$id => true];
            $current = $category;

            while ($current->parentId !== null) {
                $parentId = $current->parentId;
                if (isset($seen[$parentId])) {
                    throw new InvalidCatalogException(sprintf('Category cycle detected at "%s"', $parentId));
                }

                $seen[$parentId] = true;
                $current = $categories[$parentId];
            }
        }
    }

    /**
     * @param array<string, Category> $categories
     *
     * @return array<string, Product>
     */
    private static function buildProducts(mixed $rows, array $categories, Rules $rules): array
    {
        $rows = self::requireList($rows, 'catalog.products');
        $products = [];

        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                throw new InvalidCatalogException(sprintf('catalog.products[%d] must be an object', $index));
            }

            $id = self::requireString($row['id'] ?? null, sprintf('catalog.products[%d].id', $index));
            $name = self::requireString($row['name'] ?? null, sprintf('catalog.products[%d].name', $index));

            $price = $row['price'] ?? null;
            if (!is_int($price) || $price <= 0) {
                throw new InvalidCatalogException(
                    sprintf('catalog.products[%d].price must be an integer > 0', $index),
                );
            }

            $categoryIds = $row['category_ids'] ?? null;
            if (!is_array($categoryIds) || !array_is_list($categoryIds) || $categoryIds === []) {
                throw new InvalidCatalogException(
                    sprintf('catalog.products[%d].category_ids must be a non-empty list', $index),
                );
            }

            foreach ($categoryIds as $categoryId) {
                if (!is_string($categoryId) || $categoryId === '') {
                    throw new InvalidCatalogException(
                        sprintf('catalog.products[%d].category_ids must contain non-empty strings', $index),
                    );
                }

                if (!isset($categories[$categoryId])) {
                    throw new InvalidCatalogException(
                        sprintf('Product "%s" references unknown category "%s"', $id, $categoryId),
                    );
                }
            }

            $legalEntityId = self::requireString(
                $row['legal_entity_id'] ?? null,
                sprintf('catalog.products[%d].legal_entity_id', $index),
            );

            if (!$rules->hasLegalEntity($legalEntityId)) {
                throw new InvalidCatalogException(
                    sprintf('Product "%s" references unknown legal entity "%s"', $id, $legalEntityId),
                );
            }

            if (isset($products[$id])) {
                throw new InvalidCatalogException(sprintf('Duplicate product id "%s"', $id));
            }

            $products[$id] = new Product($id, $name, $price, array_values($categoryIds), $legalEntityId);
        }

        return $products;
    }

    /**
     * @param array<string, Category> $categories
     *
     * @return list<CategoryPromotion>
     */
    private static function buildPromotions(mixed $rows, array $categories): array
    {
        $rows = self::requireList($rows, 'catalog.promotions');
        $promotions = [];
        $promotionIds = [];
        $categoriesWithPromotion = [];

        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                throw new InvalidCatalogException(sprintf('catalog.promotions[%d] must be an object', $index));
            }

            $id = self::requireString($row['id'] ?? null, sprintf('catalog.promotions[%d].id', $index));
            $categoryId = self::requireString(
                $row['category_id'] ?? null,
                sprintf('catalog.promotions[%d].category_id', $index),
            );

            if (!isset($categories[$categoryId])) {
                throw new InvalidCatalogException(
                    sprintf('Promotion "%s" references unknown category "%s"', $id, $categoryId),
                );
            }

            $percent = $row['percent'] ?? null;
            if (!is_int($percent) || $percent < 0 || $percent > 100) {
                throw new InvalidCatalogException(
                    sprintf('catalog.promotions[%d].percent must be an integer between 0 and 100', $index),
                );
            }

            $validFrom = self::requireDate($row['valid_from'] ?? null, sprintf('catalog.promotions[%d].valid_from', $index));
            $validTo = self::requireDate($row['valid_to'] ?? null, sprintf('catalog.promotions[%d].valid_to', $index));
            if ($validFrom > $validTo) {
                throw new InvalidCatalogException(
                    sprintf('Promotion "%s" starts after it ends', $id),
                );
            }

            if (isset($promotionIds[$id])) {
                throw new InvalidCatalogException(sprintf('Duplicate promotion id "%s"', $id));
            }

            if (isset($categoriesWithPromotion[$categoryId])) {
                throw new InvalidCatalogException(
                    sprintf('Category "%s" has more than one promotion', $categoryId),
                );
            }

            $promotionIds[$id] = true;
            $categoriesWithPromotion[$categoryId] = true;
            $promotions[] = new CategoryPromotion($id, $categoryId, $percent, $validFrom, $validTo);
        }

        return $promotions;
    }

    /**
     * @return list<mixed>
     */
    private static function requireList(mixed $value, string $name): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidCatalogException(sprintf('%s must be a list', $name));
        }

        return $value;
    }

    private static function requireString(mixed $value, string $name): string
    {
        if (!is_string($value) || $value === '') {
            throw new InvalidCatalogException(sprintf('%s must be a non-empty string', $name));
        }

        return $value;
    }

    private static function requireDate(mixed $value, string $name): string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new InvalidCatalogException(sprintf('%s must be a date in Y-m-d format', $name));
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));
        if (!checkdate($month, $day, $year)) {
            throw new InvalidCatalogException(sprintf('%s is not a valid date', $name));
        }

        return $value;
    }
}
