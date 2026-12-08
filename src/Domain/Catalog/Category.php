<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

final class Category
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $parentId,
        public readonly bool $hidden,
    ) {
    }
}
