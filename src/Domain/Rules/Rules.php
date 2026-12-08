<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Exception\InvalidCatalogException;

/**
 * Store rules: legal entities in display order, gift, a common threshold and delivery tariffs.
 */
final class Rules
{
    /**
     * @param array<string, string> $legalEntities id => name, order preserved
     */
    private function __construct(
        public readonly array $legalEntities,
        public readonly string $giftId,
        public readonly string $giftName,
        public readonly int $threshold,
        public readonly int $courierCost,
        public readonly int $expressCost,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $entities = $data['legal_entities'] ?? null;
        if (!is_array($entities) || !array_is_list($entities) || $entities === []) {
            throw new InvalidCatalogException('rules.legal_entities must be a non-empty list');
        }

        $legalEntities = [];
        foreach ($entities as $index => $entity) {
            if (!is_array($entity)) {
                throw new InvalidCatalogException(sprintf('rules.legal_entities[%d] must be an object', $index));
            }

            $id = $entity['id'] ?? null;
            $name = $entity['name'] ?? null;
            if (!is_string($id) || $id === '' || !is_string($name) || $name === '') {
                throw new InvalidCatalogException(
                    sprintf('rules.legal_entities[%d] must have a non-empty id and name', $index),
                );
            }

            if (isset($legalEntities[$id])) {
                throw new InvalidCatalogException(sprintf('Duplicate legal entity id "%s"', $id));
            }

            $legalEntities[$id] = $name;
        }

        $gift = $data['gift'] ?? null;
        if (
            !is_array($gift)
            || !is_string($gift['id'] ?? null)
            || $gift['id'] === ''
            || !is_string($gift['name'] ?? null)
            || $gift['name'] === ''
        ) {
            throw new InvalidCatalogException('rules.gift must have a non-empty id and name');
        }

        $threshold = $data['threshold'] ?? null;
        if (!is_int($threshold) || $threshold < 0) {
            throw new InvalidCatalogException('rules.threshold must be an integer >= 0');
        }

        $delivery = $data['delivery'] ?? null;
        if (!is_array($delivery)) {
            throw new InvalidCatalogException('rules.delivery must be an object');
        }

        $courierCost = $delivery['courier'] ?? null;
        if (!is_int($courierCost) || $courierCost < 0) {
            throw new InvalidCatalogException('rules.delivery.courier must be an integer >= 0');
        }

        $expressCost = $delivery['express'] ?? null;
        if (!is_int($expressCost) || $expressCost <= 0) {
            throw new InvalidCatalogException('rules.delivery.express must be an integer > 0');
        }

        return new self(
            legalEntities: $legalEntities,
            giftId: $gift['id'],
            giftName: $gift['name'],
            threshold: $threshold,
            courierCost: $courierCost,
            expressCost: $expressCost,
        );
    }

    public function hasLegalEntity(string $id): bool
    {
        return isset($this->legalEntities[$id]);
    }

    public function legalEntityName(string $id): string
    {
        if (!isset($this->legalEntities[$id])) {
            throw new InvalidCatalogException(sprintf('Unknown legal entity "%s"', $id));
        }

        return $this->legalEntities[$id];
    }

    /**
     * @return list<string>
     */
    public function legalEntityIds(): array
    {
        return array_keys($this->legalEntities);
    }
}
