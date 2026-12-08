<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    /**
     * @dataProvider chains
     *
     * @param list<int> $expectedDiscounts
     */
    public function testSequentialDiscounts(int $base, int $expectedAmount, array $expectedDiscounts): void
    {
        $amount = $base;
        $discounts = [];

        foreach ([5, 10, 5] as $percent) {
            $discount = Money::applyPercent($amount, $percent);
            $discounts[] = $discount;
            $amount -= $discount;
        }

        self::assertSame($expectedDiscounts, $discounts);
        self::assertSame($expectedAmount, $amount);
        self::assertSame($base - $amount, array_sum($discounts));
    }

    /**
     * @return array<string, array{int, int, list<int>}>
     */
    public static function chains(): array
    {
        return [
            '10' => [10, 8, [1, 1, 0]],
            '19' => [19, 15, [1, 2, 1]],
            '99' => [99, 81, [5, 9, 4]],
            '1990' => [1990, 1616, [100, 189, 85]],
        ];
    }

    public function testRoundsHalfUp(): void
    {
        self::assertSame(1, Money::applyPercent(10, 5));
        self::assertSame(0, Money::applyPercent(9, 5));
        self::assertSame(2, Money::applyPercent(15, 10));
        self::assertSame(2, Money::applyPercent(15, 15));
    }

    public function testZeroPercent(): void
    {
        self::assertSame(0, Money::applyPercent(1990, 0));
    }

    public function testHundredPercent(): void
    {
        self::assertSame(1990, Money::applyPercent(1990, 100));
    }
}
