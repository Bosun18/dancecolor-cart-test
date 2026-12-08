<?php

declare(strict_types=1);

namespace App\Domain\Cart;

use App\Domain\Result\LineResult;
use App\Domain\Result\PaymentResult;
use App\Domain\Rules\Rules;

/**
 * Splits the payable amount into two payments. Paid delivery goes to the legal
 * entity with the bigger goods sum; on a tie the first entity in the rules wins.
 */
final class PaymentSplitter
{
    /**
     * @param list<LineResult> $lines
     *
     * @return list<PaymentResult>
     */
    public function split(array $lines, int $deliveryPrice, Rules $rules): array
    {
        $entityIds = $rules->legalEntityIds();
        $goods = array_fill_keys($entityIds, 0);

        foreach ($lines as $line) {
            $goods[$line->legalEntityId] += $line->amount;
        }

        $beneficiary = $entityIds[0];
        foreach ($entityIds as $entityId) {
            if ($goods[$entityId] > $goods[$beneficiary]) {
                $beneficiary = $entityId;
            }
        }

        $payments = [];
        foreach ($entityIds as $entityId) {
            $payments[] = new PaymentResult(
                legalEntityId: $entityId,
                legalEntityName: $rules->legalEntityName($entityId),
                amount: $goods[$entityId] + ($entityId === $beneficiary ? $deliveryPrice : 0),
            );
        }

        return $payments;
    }
}
