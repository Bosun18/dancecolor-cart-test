<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidCatalogException;
use JsonException;

/**
 * Reads and decodes a JSON configuration file.
 */
final class JsonFile
{
    /**
     * @return array<string, mixed>
     */
    public static function read(string $path): array
    {
        if (!is_file($path)) {
            throw new InvalidCatalogException(sprintf('Configuration file not found: %s', $path));
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new InvalidCatalogException(sprintf('Cannot read configuration file: %s', $path));
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidCatalogException(
                sprintf('Invalid JSON in %s: %s', $path, $exception->getMessage()),
                0,
                $exception,
            );
        }

        if (!is_array($data)) {
            throw new InvalidCatalogException(sprintf('Configuration root must be an object: %s', $path));
        }

        return $data;
    }
}
