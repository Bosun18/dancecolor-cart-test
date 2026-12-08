<?php

declare(strict_types=1);

namespace App\Domain\Rules;

interface RulesRepository
{
    public function get(): Rules;
}
