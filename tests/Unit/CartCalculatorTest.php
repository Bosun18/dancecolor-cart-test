<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Cart\CartCalculator;
use App\Domain\Cart\CartLine;
use App\Domain\Cart\Customer;
use App\Domain\Cart\DeliveryMethod;
use App\Domain\Catalog\JsonCatalogRepository;
use App\Domain\Exception\PromoCodeException;
use App\Domain\Exception\UnknownProductException;
use App\Domain\Promotion\JsonPromoCodeRepository;
use App\Domain\Promotion\PromoCode;
use App\Domain\Promotion\PromoCodeRepository;
use App\Domain\Result\CalculationResult;
use App\Domain\Result\LineResult;
use App\Domain\Result\PaymentResult;
use App\Domain\Rules\JsonRulesRepository;
use App\Tests\Support\InMemoryPromoCodeRepository;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class CartCalculatorTest extends TestCase
{
    public function testCalculatesDemoCartWithPromoCode(): void
    {
        $result = $this->calculateMainCart(' sport5 ');

        self::assertSame([1616, 989, 884], $this->amounts($result));
        self::assertSame([100, 65, 49], $this->buyerDiscounts($result));
        self::assertSame([189, 184, 0], $this->promotionDiscounts($result));
        self::assertSame([85, 52, 47], $this->promoCodeDiscounts($result));
        self::assertNotNull($result->lines[0]->promotion);
        self::assertSame('Протеин −10%', $result->lines[0]->promotion->name);

        self::assertSame(4260, $result->subtotal);
        self::assertSame(771, $result->discountTotal);
        self::assertSame(3489, $result->goodsTotal);

        self::assertNotNull($result->promoCode);
        self::assertSame('SPORT5', $result->promoCode->code);
        self::assertSame(5, $result->promoCode->percent);
        self::assertSame(184, $result->promoCode->discount);

        self::assertNull($result->gift);
        self::assertSame(DeliveryMethod::Courier, $result->delivery->method);
        self::assertSame(300, $result->delivery->price);
        self::assertFalse($result->delivery->free);
        self::assertSame(3789, $result->total);

        self::assertSame(['le-1', 'le-2'], $this->paymentEntities($result));
        self::assertSame([2905, 884], $this->paymentAmounts($result));

        $this->assertInvariant($result);
    }

    public function testHiddenCategoryProductHasNoPromotion(): void
    {
        $result = $this->calculateMainCart(null);

        self::assertNull($result->lines[2]->promotion);
        self::assertSame(931, $result->lines[2]->amount);
    }

    public function testMergesDuplicateProductLinesBeforeDiscounts(): void
    {
        $result = $this->calculator()->calculate(
            [new CartLine('p-shaker-600', 1), new CartLine('p-shaker-600', 1)],
            new Customer(true),
            null,
            DeliveryMethod::Pickup,
            $this->now(),
        );

        self::assertCount(1, $result->lines);
        self::assertSame(2, $result->lines[0]->quantity);
        self::assertSame(980, $result->lines[0]->baseAmount);
        self::assertSame(49, $result->lines[0]->buyerDiscount);
        self::assertSame(931, $result->lines[0]->amount);
    }

    public function testMergedDuplicateLinesMatchSingleLine(): void
    {
        $duplicates = $this->calculator()->calculate(
            [new CartLine('p-shaker-600', 1), new CartLine('p-shaker-600', 1)],
            new Customer(true),
            null,
            DeliveryMethod::Pickup,
            $this->now(),
        );
        $single = $this->calculator()->calculate(
            [new CartLine('p-shaker-600', 2)],
            new Customer(true),
            null,
            DeliveryMethod::Pickup,
            $this->now(),
        );

        self::assertSame($single->goodsTotal, $duplicates->goodsTotal);
        self::assertSame($single->total, $duplicates->total);
        self::assertSame($single->lines[0]->quantity, $duplicates->lines[0]->quantity);
        self::assertSame($single->lines[0]->baseAmount, $duplicates->lines[0]->baseAmount);
        self::assertSame($single->lines[0]->buyerDiscount, $duplicates->lines[0]->buyerDiscount);
        self::assertSame($single->lines[0]->amount, $duplicates->lines[0]->amount);
    }

    public function testWithoutPromoCode(): void
    {
        $result = $this->calculateMainCart(null);

        self::assertSame([1701, 1041, 931], $this->amounts($result));
        self::assertSame(3673, $result->goodsTotal);
        self::assertNull($result->promoCode);
        self::assertSame(300, $result->delivery->price);
        self::assertSame(3973, $result->total);
        self::assertSame([3042, 931], $this->paymentAmounts($result));

        $this->assertInvariant($result);
    }

    public function testUnregisteredCustomerHasNoBuyerDiscount(): void
    {
        $result = $this->calculator()->calculate(
            $this->mainLines(),
            new Customer(false),
            null,
            DeliveryMethod::Courier,
            $this->now(),
        );

        self::assertSame([0, 0, 0], $this->buyerDiscounts($result));
        self::assertSame([1791, 1096, 980], $this->amounts($result));
        self::assertSame(3867, $result->goodsTotal);

        $this->assertInvariant($result);
    }

    public function testGiftAndFreeCourierAtThreshold(): void
    {
        $result = $this->calculator()->calculate(
            $this->largeLines(),
            new Customer(true),
            null,
            DeliveryMethod::Courier,
            $this->now(),
        );

        self::assertSame(5375, $result->goodsTotal);
        self::assertNotNull($result->gift);
        self::assertSame('gift-shaker', $result->gift->id);
        self::assertSame(1, $result->gift->quantity);
        self::assertSame(0, $result->delivery->price);
        self::assertTrue($result->delivery->free);
        self::assertSame(5375, $result->total);
        self::assertSame([4444, 931], $this->paymentAmounts($result));

        $this->assertInvariant($result);
    }

    public function testExpressIsAlwaysPaid(): void
    {
        $result = $this->calculator()->calculate(
            $this->largeLines(),
            new Customer(true),
            null,
            DeliveryMethod::Express,
            $this->now(),
        );

        self::assertSame(500, $result->delivery->price);
        self::assertFalse($result->delivery->free);
        self::assertSame(5875, $result->total);
        self::assertSame([4944, 931], $this->paymentAmounts($result));

        $this->assertInvariant($result);
    }

    public function testPickupIsFree(): void
    {
        $result = $this->calculator()->calculate(
            $this->mainLines(),
            new Customer(true),
            null,
            DeliveryMethod::Pickup,
            $this->now(),
        );

        self::assertSame(0, $result->delivery->price);
        self::assertTrue($result->delivery->free);
        self::assertSame(3673, $result->total);
    }

    public function testPromoCodeMinTotalIsCheckedAgainstGoodsBeforeCode(): void
    {
        $repository = new InMemoryPromoCodeRepository([
            new PromoCode('BIG', 5, '2025-01-01', '2027-12-31', 5000),
        ]);

        try {
            $this->calculator($repository)->calculate(
                $this->mainLines(),
                new Customer(true),
                'BIG',
                DeliveryMethod::Courier,
                $this->now(),
            );
            self::fail('Expected PromoCodeException');
        } catch (PromoCodeException $exception) {
            self::assertSame(PromoCodeException::REASON_MIN_AMOUNT, $exception->reason);
            self::assertSame('min_amount', $exception->details['reason']);
            self::assertSame(5000, $exception->details['min_total']);
            self::assertSame(3673, $exception->details['goods_total']);
        }
    }

    public function testFuturePromoCodeIsRejected(): void
    {
        $repository = new InMemoryPromoCodeRepository([
            new PromoCode('FUTURE', 5, '2028-01-01', '2029-12-31', 0),
        ]);

        try {
            $this->calculator($repository)->calculate(
                $this->mainLines(),
                new Customer(true),
                'FUTURE',
                DeliveryMethod::Courier,
                $this->now(),
            );
            self::fail('Expected PromoCodeException');
        } catch (PromoCodeException $exception) {
            self::assertSame(PromoCodeException::REASON_NOT_STARTED, $exception->reason);
            self::assertSame('not_started', $exception->details['reason']);
        }
    }

    public function testPromoCodeAppliesAtExactMinTotal(): void
    {
        $repository = new InMemoryPromoCodeRepository([
            new PromoCode('EXACT', 5, '2025-01-01', '2027-12-31', 3673),
        ]);

        $result = $this->calculator($repository)->calculate(
            $this->mainLines(),
            new Customer(true),
            'EXACT',
            DeliveryMethod::Pickup,
            $this->now(),
        );

        self::assertNotNull($result->promoCode);
        self::assertSame(184, $result->promoCode->discount);
    }

    public function testPromoCodeRejectedJustBelowMinTotal(): void
    {
        $repository = new InMemoryPromoCodeRepository([
            new PromoCode('TOO_BIG', 5, '2025-01-01', '2027-12-31', 3674),
        ]);

        try {
            $this->calculator($repository)->calculate(
                $this->mainLines(),
                new Customer(true),
                'TOO_BIG',
                DeliveryMethod::Pickup,
                $this->now(),
            );
            self::fail('Expected PromoCodeException');
        } catch (PromoCodeException $exception) {
            self::assertSame(PromoCodeException::REASON_MIN_AMOUNT, $exception->reason);
            self::assertSame(3674, $exception->details['min_total']);
            self::assertSame(3673, $exception->details['goods_total']);
        }
    }

    public function testPromoCodeIgnoresCaseAndSpaces(): void
    {
        $result = $this->calculator()->calculate(
            $this->mainLines(),
            new Customer(true),
            '  SpOrT5  ',
            DeliveryMethod::Pickup,
            $this->now(),
        );

        self::assertNotNull($result->promoCode);
        self::assertSame('SPORT5', $result->promoCode->code);
    }

    public function testExpiredPromoCodeIsRejected(): void
    {
        $repository = new InMemoryPromoCodeRepository([
            new PromoCode('OLD', 5, '2024-01-01', '2024-12-31', 0),
        ]);

        try {
            $this->calculator($repository)->calculate(
                $this->mainLines(),
                new Customer(true),
                'OLD',
                DeliveryMethod::Courier,
                $this->now(),
            );
            self::fail('Expected PromoCodeException');
        } catch (PromoCodeException $exception) {
            self::assertSame(PromoCodeException::REASON_EXPIRED, $exception->reason);
            self::assertSame('expired', $exception->details['reason']);
        }
    }

    public function testUnknownPromoCodeIsRejected(): void
    {
        try {
            $this->calculator(new InMemoryPromoCodeRepository([]))->calculate(
                $this->mainLines(),
                new Customer(true),
                'NOPE',
                DeliveryMethod::Courier,
                $this->now(),
            );
            self::fail('Expected PromoCodeException');
        } catch (PromoCodeException $exception) {
            self::assertSame(PromoCodeException::REASON_NOT_FOUND, $exception->reason);
            self::assertSame('not_found', $exception->details['reason']);
        }
    }

    public function testUnknownProductIsRejected(): void
    {
        try {
            $this->calculator()->calculate(
                [new CartLine('p-missing', 1), new CartLine('p-also-missing', 2)],
                new Customer(true),
                null,
                DeliveryMethod::Pickup,
                $this->now(),
            );
            self::fail('Expected UnknownProductException');
        } catch (UnknownProductException $exception) {
            self::assertSame(['p-missing', 'p-also-missing'], $exception->productIds);
        }
    }

    private function calculateMainCart(?string $promoCode): CalculationResult
    {
        return $this->calculator()->calculate(
            $this->mainLines(),
            new Customer(true),
            $promoCode,
            DeliveryMethod::Courier,
            $this->now(),
        );
    }

    /**
     * @return list<CartLine>
     */
    private function mainLines(): array
    {
        return [
            new CartLine('p-whey-900', 1),
            new CartLine('p-bcaa-300', 1),
            new CartLine('p-shaker-600', 2),
        ];
    }

    /**
     * @return list<CartLine>
     */
    private function largeLines(): array
    {
        return [
            new CartLine('p-whey-900', 2),
            new CartLine('p-bcaa-300', 1),
            new CartLine('p-shaker-600', 2),
        ];
    }

    private function calculator(?PromoCodeRepository $repository = null): CartCalculator
    {
        $rules = (new JsonRulesRepository($this->dataPath('rules.json')))->get();
        $catalog = (new JsonCatalogRepository($this->dataPath('catalog.json'), $rules))->get();

        return new CartCalculator(
            $catalog,
            $rules,
            $repository ?? new JsonPromoCodeRepository($this->dataPath('promo-codes.json')),
        );
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-08 12:00:00', new DateTimeZone('Europe/Moscow'));
    }

    /**
     * @return list<int>
     */
    private function amounts(CalculationResult $result): array
    {
        return array_map(static fn (LineResult $line): int => $line->amount, $result->lines);
    }

    /**
     * @return list<int>
     */
    private function buyerDiscounts(CalculationResult $result): array
    {
        return array_map(static fn (LineResult $line): int => $line->buyerDiscount, $result->lines);
    }

    /**
     * @return list<int>
     */
    private function promotionDiscounts(CalculationResult $result): array
    {
        return array_map(
            static fn (LineResult $line): int => $line->promotion === null ? 0 : $line->promotion->discount,
            $result->lines,
        );
    }

    /**
     * @return list<int>
     */
    private function promoCodeDiscounts(CalculationResult $result): array
    {
        return array_map(static fn (LineResult $line): int => $line->promoCodeDiscount, $result->lines);
    }

    /**
     * @return list<string>
     */
    private function paymentEntities(CalculationResult $result): array
    {
        return array_map(
            static fn (PaymentResult $payment): string => $payment->legalEntityId,
            $result->payments,
        );
    }

    /**
     * @return list<int>
     */
    private function paymentAmounts(CalculationResult $result): array
    {
        return array_map(static fn (PaymentResult $payment): int => $payment->amount, $result->payments);
    }

    private function assertInvariant(CalculationResult $result): void
    {
        $discounts = 0;

        foreach ($result->lines as $line) {
            $promotionDiscount = $line->promotion === null ? 0 : $line->promotion->discount;
            self::assertSame(
                $line->baseAmount - $line->amount,
                $line->buyerDiscount + $promotionDiscount + $line->promoCodeDiscount,
            );
            $discounts += $line->buyerDiscount + $promotionDiscount + $line->promoCodeDiscount;
        }

        self::assertSame(
            $result->subtotal,
            array_sum(array_map(static fn (LineResult $line): int => $line->baseAmount, $result->lines)),
        );
        self::assertSame($result->goodsTotal, array_sum($this->amounts($result)));
        self::assertSame($result->subtotal - $result->goodsTotal, $discounts);
        self::assertSame($result->discountTotal, $discounts);
        self::assertSame($result->total, $result->goodsTotal + $result->delivery->price);
        self::assertSame($result->total, array_sum($this->paymentAmounts($result)));
    }

    private function dataPath(string $file): string
    {
        return dirname(__DIR__, 2) . '/data/' . $file;
    }
}
