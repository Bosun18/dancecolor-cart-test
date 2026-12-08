<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Catalog\Category;
use App\Domain\Catalog\CategoryTree;
use PHPUnit\Framework\TestCase;

final class CategoryTreeTest extends TestCase
{
    private CategoryTree $tree;

    protected function setUp(): void
    {
        $this->tree = CategoryTree::fromCategories([
            'cat-sport' => new Category('cat-sport', 'Спорт', null, false),
            'cat-protein' => new Category('cat-protein', 'Протеин', 'cat-sport', false),
            'cat-bcaa' => new Category('cat-bcaa', 'BCAA', 'cat-sport', false),
            'cat-shakers' => new Category('cat-shakers', 'Шейкеры', 'cat-sport', true),
            'cat-hidden-child' => new Category('cat-hidden-child', 'Скрытый потомок', 'cat-shakers', false),
        ]);
    }

    public function testChainIncludesSelfAndAncestors(): void
    {
        self::assertSame(['cat-protein', 'cat-sport'], $this->tree->chain('cat-protein'));
        self::assertSame(['cat-sport'], $this->tree->chain('cat-sport'));
        self::assertSame([], $this->tree->chain('cat-missing'));
    }

    public function testDescendants(): void
    {
        self::assertSame(
            ['cat-bcaa', 'cat-hidden-child', 'cat-protein', 'cat-shakers'],
            $this->tree->descendants('cat-sport'),
        );
        self::assertSame([], $this->tree->descendants('cat-protein'));
    }

    public function testHiddenFlags(): void
    {
        self::assertTrue($this->tree->isHidden('cat-shakers'));
        self::assertFalse($this->tree->isHidden('cat-protein'));
        self::assertTrue($this->tree->isHidden('cat-missing'));
    }

    public function testHiddenBranchIncludesVisibleChildOfHiddenCategory(): void
    {
        self::assertFalse($this->tree->isHidden('cat-hidden-child'));
        self::assertTrue($this->tree->isHiddenBranch('cat-hidden-child'));
        self::assertTrue($this->tree->isHiddenBranch('cat-shakers'));
        self::assertFalse($this->tree->isHiddenBranch('cat-protein'));
    }
}
