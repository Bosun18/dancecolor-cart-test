<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Cart\PaymentSplitter;
use App\Domain\Result\LineResult;
use App\Domain\Result\PaymentResult;
use App\Domain\Rules\Rules;
use PHPUnit\Framework\TestCase;

final class PaymentSplitterTest extends TestCase
{
    private PaymentSplitter $splitter;

    private Rules $rules;

    protected function setUp(): void
    {
        $this->splitter = new PaymentSplitter();
        $this->rules = Rules::fromArray([
            'legal_entities' => [
                ['id' => 'le-1', 'name' => 'ООО «ДансКолор Спорт»'],
                ['id' => 'le-2', 'name' => 'ИП Смирнов А. В.'],
            ],
            'gift' => ['id' => 'gift-shaker', 'name' => 'Шейкер-подарок 600 мл'],
            'threshold' => 5000,
            'delivery' => ['courier' => 300, 'express' => 500],
        ]);
    }

    public function testSplitsGoodsByLegalEntityAndAddsDeliveryToBiggerOne(): void
    {
        $payments = $this->splitter->split(
            [$this->line('le-1', 2605), $this->line('le-2', 884)],
            300,
            $this->rules,
        );

        self::assertSame(['le-1', 'le-2'], $this->entityIds($payments));
        self::assertSame([2905, 884], $this->amounts($payments));
        self::assertSame(3789, $this->sum($payments));
    }

    public function testCartOfSingleLegalEntityKeepsZeroPayment(): void
    {
        $payments = $this->splitter->split([$this->line('le-2', 500)], 300, $this->rules);

        self::assertSame(['le-1', 'le-2'], $this->entityIds($payments));
        self::assertSame([0, 800], $this->amounts($payments));
    }

    public function testTieGoesToFirstLegalEntityInRules(): void
    {
        $payments = $this->splitter->split(
            [$this->line('le-1', 1000), $this->line('le-2', 1000)],
            300,
            $this->rules,
        );

        self::assertSame([1300, 1000], $this->amounts($payments));
    }

    public function testFreeDeliveryKeepsGoodsOnly(): void
    {
        $payments = $this->splitter->split(
            [$this->line('le-1', 1000), $this->line('le-2', 500)],
            0,
            $this->rules,
        );

        self::assertSame([1000, 500], $this->amounts($payments));
    }

    public function testExpressDeliveryGoesToBiggerEntity(): void
    {
        $payments = $this->splitter->split(
            [$this->line('le-1', 2000), $this->line('le-2', 1000)],
            500,
            $this->rules,
        );

        self::assertSame([2500, 1000], $this->amounts($payments));
        self::assertSame(3500, $this->sum($payments));
    }

    public function testWithoutLinesDeliveryGoesToFirstEntity(): void
    {
        $payments = $this->splitter->split([], 300, $this->rules);

        self::assertSame([300, 0], $this->amounts($payments));
    }

    public function testPaymentNamesComeFromRules(): void
    {
        $payments = $this->splitter->split([$this->line('le-1', 100)], 0, $this->rules);

        self::assertSame('ООО «ДансКолор Спорт»', $payments[0]->legalEntityName);
        self::assertSame('ИП Смирнов А. В.', $payments[1]->legalEntityName);
    }

    private function line(string $legalEntityId, int $amount): LineResult
    {
        return new LineResult(
            productId: 'p-1',
            name: 'Товар',
            quantity: 1,
            unitPrice: $amount,
            baseAmount: $amount,
            buyerDiscount: 0,
            promotion: null,
            promoCodeDiscount: 0,
            amount: $amount,
            legalEntityId: $legalEntityId,
        );
    }

    /**
     * @param list<PaymentResult> $payments
     *
     * @return list<string>
     */
    private function entityIds(array $payments): array
    {
        return array_map(static fn (PaymentResult $payment): string => $payment->legalEntityId, $payments);
    }

    /**
     * @param list<PaymentResult> $payments
     *
     * @return list<int>
     */
    private function amounts(array $payments): array
    {
        return array_map(static fn (PaymentResult $payment): int => $payment->amount, $payments);
    }

    /**
     * @param list<PaymentResult> $payments
     */
    private function sum(array $payments): int
    {
        return array_sum($this->amounts($payments));
    }
}
