<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\JsonFile;
use App\Domain\Rules\Rules;

final class JsonCatalogRepository implements CatalogRepository
{
    public function __construct(
        private readonly string $path,
        private readonly Rules $rules,
    ) {
    }

    public function get(): Catalog
    {
        return Catalog::fromArray(JsonFile::read($this->path), $this->rules);
    }
}
