<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Cart\DeliveryMethod;
use App\Domain\Cart\GiftAndDelivery;
use App\Domain\Result\DeliveryResult;
use App\Domain\Rules\Rules;
use PHPUnit\Framework\TestCase;

final class GiftAndDeliveryTest extends TestCase
{
    private GiftAndDelivery $giftAndDelivery;

    private Rules $rules;

    protected function setUp(): void
    {
        $this->giftAndDelivery = new GiftAndDelivery();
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

    public function testGiftBelowThreshold(): void
    {
        self::assertNull($this->giftAndDelivery->gift(4999, $this->rules));
    }

    public function testGiftAtThreshold(): void
    {
        $gift = $this->giftAndDelivery->gift(5000, $this->rules);

        self::assertNotNull($gift);
        self::assertSame('gift-shaker', $gift->id);
        self::assertSame('Шейкер-подарок 600 мл', $gift->name);
        self::assertSame(1, $gift->quantity);
    }

    public function testGiftAboveThreshold(): void
    {
        self::assertNotNull($this->giftAndDelivery->gift(7000, $this->rules));
    }

    public function testPickupIsAlwaysFree(): void
    {
        $delivery = $this->giftAndDelivery->delivery(100, DeliveryMethod::Pickup, $this->rules);

        self::assertSame(0, $delivery->price);
        self::assertTrue($delivery->free);
        self::assertSame(DeliveryMethod::Pickup, $delivery->method);
    }

    public function testCourierBelowThreshold(): void
    {
        $delivery = $this->giftAndDelivery->delivery(4999, DeliveryMethod::Courier, $this->rules);

        self::assertSame(300, $delivery->price);
        self::assertFalse($delivery->free);
    }

    public function testCourierAtThresholdIsFree(): void
    {
        $delivery = $this->giftAndDelivery->delivery(5000, DeliveryMethod::Courier, $this->rules);

        self::assertSame(0, $delivery->price);
        self::assertTrue($delivery->free);
    }

    public function testCourierAboveThresholdIsFree(): void
    {
        self::assertSame(0, $this->giftAndDelivery->delivery(9999, DeliveryMethod::Courier, $this->rules)->price);
    }

    /**
     * @dataProvider expressTotals
     */
    public function testExpressIsNeverFree(int $goodsTotal): void
    {
        $delivery = $this->giftAndDelivery->delivery($goodsTotal, DeliveryMethod::Express, $this->rules);

        self::assertSame(500, $delivery->price);
        self::assertFalse($delivery->free);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function expressTotals(): array
    {
        return [
            'below threshold' => [4999],
            'at threshold' => [5000],
            'above threshold' => [10000],
        ];
    }

    public function testDeliveryResultShape(): void
    {
        $delivery = $this->giftAndDelivery->delivery(1000, DeliveryMethod::Courier, $this->rules);

        self::assertInstanceOf(DeliveryResult::class, $delivery);
        self::assertSame(DeliveryMethod::Courier, $delivery->method);
    }
}
