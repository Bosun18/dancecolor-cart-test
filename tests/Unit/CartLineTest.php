<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Cart\CartLine;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CartLineTest extends TestCase
{
    public function testAcceptsValidLine(): void
    {
        $line = new CartLine('p-shaker-600', 2);

        self::assertSame('p-shaker-600', $line->productId);
        self::assertSame(2, $line->quantity);
    }

    /**
     * @dataProvider invalidLines
     */
    public function testRejectsInvalidLine(string $productId, int $quantity): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CartLine($productId, $quantity);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function invalidLines(): array
    {
        return [
            'zero quantity' => ['p-shaker-600', 0],
            'negative quantity' => ['p-shaker-600', -1],
            'empty product id' => ['', 1],
        ];
    }
}
