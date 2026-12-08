<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use RuntimeException;

/**
 * Raised when the JSON configuration cannot be trusted: broken structure,
 * missing references, out-of-range percentages.
 */
final class InvalidCatalogException extends RuntimeException
{
}
