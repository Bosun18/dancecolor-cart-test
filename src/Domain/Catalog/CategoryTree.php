<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/**
 * Read-only view of the category hierarchy.
 */
final class CategoryTree
{
    /**
     * @param array<string, Category> $categories
     */
    private function __construct(private readonly array $categories)
    {
    }

    /**
     * @param array<string, Category> $categories
     */
    public static function fromCategories(array $categories): self
    {
        return new self($categories);
    }

    /**
     * Category itself followed by its ancestors.
     *
     * @return list<string>
     */
    public function chain(string $categoryId): array
    {
        $chain = [];
        $current = $this->categories[$categoryId] ?? null;

        while ($current !== null) {
            $chain[] = $current->id;
            $current = $current->parentId === null ? null : ($this->categories[$current->parentId] ?? null);
        }

        return $chain;
    }

    /**
     * @return list<string>
     */
    public function descendants(string $categoryId): array
    {
        $descendants = [];

        foreach ($this->categories as $category) {
            if ($category->id !== $categoryId && in_array($categoryId, $this->chain($category->id), true)) {
                $descendants[] = $category->id;
            }
        }

        sort($descendants);

        return $descendants;
    }

    /**
     * Own visibility flag; an unknown category is treated as hidden.
     */
    public function isHidden(string $categoryId): bool
    {
        $category = $this->categories[$categoryId] ?? null;

        return $category === null || $category->hidden;
    }

    /**
     * True when the category or any of its ancestors is hidden.
     */
    public function isHiddenBranch(string $categoryId): bool
    {
        foreach ($this->chain($categoryId) as $id) {
            if ($this->categories[$id]->hidden) {
                return true;
            }
        }

        return false;
    }
}
