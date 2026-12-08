<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

use App\Domain\Date;
use App\Domain\Exception\InvalidCatalogException;
use App\Domain\JsonFile;

final class JsonPromoCodeRepository implements PromoCodeRepository
{
    /** @var array<string, PromoCode>|null */
    private ?array $codes = null;

    public function __construct(private readonly string $path)
    {
    }

    /**
     * Loads and validates the file even when no promo code is requested.
     */
    public function warmup(): void
    {
        $this->load();
    }

    public function find(string $code): ?PromoCode
    {
        return $this->load()[PromoCode::normalize($code)] ?? null;
    }

    /**
     * @return array<string, PromoCode>
     */
    private function load(): array
    {
        if ($this->codes !== null) {
            return $this->codes;
        }

        $data = JsonFile::read($this->path);
        $rows = $data['promo_codes'] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new InvalidCatalogException('promo_codes must be a list');
        }

        $codes = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                throw new InvalidCatalogException(sprintf('promo_codes[%d] must be an object', $index));
            }

            $code = $row['code'] ?? null;
            if (!is_string($code) || trim($code) === '') {
                throw new InvalidCatalogException(sprintf('promo_codes[%d].code must be a non-empty string', $index));
            }

            $normalized = PromoCode::normalize($code);
            if (isset($codes[$normalized])) {
                throw new InvalidCatalogException(sprintf('Duplicate promo code "%s"', $normalized));
            }

            $percent = $row['percent'] ?? null;
            if (!is_int($percent) || $percent < 0 || $percent > 100) {
                throw new InvalidCatalogException(
                    sprintf('promo_codes[%d].percent must be an integer between 0 and 100', $index),
                );
            }

            $validFrom = Date::require($row['valid_from'] ?? null, sprintf('promo_codes[%d].valid_from', $index));
            $validTo = Date::require($row['valid_to'] ?? null, sprintf('promo_codes[%d].valid_to', $index));
            if ($validFrom > $validTo) {
                throw new InvalidCatalogException(sprintf('Promo code "%s" starts after it ends', $normalized));
            }

            $minTotal = $row['min_total'] ?? null;
            if (!is_int($minTotal) || $minTotal < 0) {
                throw new InvalidCatalogException(
                    sprintf('promo_codes[%d].min_total must be an integer >= 0', $index),
                );
            }

            $codes[$normalized] = new PromoCode($normalized, $percent, $validFrom, $validTo, $minTotal);
        }

        return $this->codes = $codes;
    }
}
