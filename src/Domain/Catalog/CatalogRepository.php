<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

interface CatalogRepository
{
    public function get(): Catalog;
}
