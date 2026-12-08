<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\JsonFile;

final class JsonRulesRepository implements RulesRepository
{
    public function __construct(private readonly string $path)
    {
    }

    public function get(): Rules
    {
        return Rules::fromArray(JsonFile::read($this->path));
    }
}
