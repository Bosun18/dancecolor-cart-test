<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\InvalidCatalogException;
use App\Domain\Promotion\JsonPromoCodeRepository;
use App\Domain\Promotion\PromoCode;
use PHPUnit\Framework\TestCase;

final class PromoCodeTest extends TestCase
{
    public function testNormalizeTrimsAndUppercases(): void
    {
        self::assertSame('SPORT5', PromoCode::normalize(' sport5 '));
        self::assertSame('SPORT5', PromoCode::normalize('Sport5'));
        self::assertSame('', PromoCode::normalize('   '));
    }

    public function testValidOnBoundaries(): void
    {
        $code = $this->promoCode();

        self::assertTrue($code->isValidOn('2025-01-01'));
        self::assertTrue($code->isValidOn('2026-06-01'));
        self::assertTrue($code->isValidOn('2027-12-31'));
        self::assertFalse($code->isValidOn('2024-12-31'));
        self::assertFalse($code->isValidOn('2028-01-01'));
    }

    public function testLoadsDemoPromoCodes(): void
    {
        $repository = new JsonPromoCodeRepository($this->dataPath('promo-codes.json'));

        $code = $repository->find(' sport5 ');

        self::assertNotNull($code);
        self::assertSame('SPORT5', $code->code);
        self::assertSame(5, $code->percent);
        self::assertSame(3000, $code->minTotal);
        self::assertNull($repository->find('unknown'));
        self::assertNull($repository->find(''));
    }

    public function testRejectsBrokenJson(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'promo');
        self::assertNotFalse($path);
        file_put_contents($path, '{"promo_codes": [');

        try {
            $this->assertInvalidFile($path);
        } finally {
            unlink($path);
        }
    }

    public function testWarmupRejectsBrokenJson(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'promo');
        self::assertNotFalse($path);
        file_put_contents($path, '{"promo_codes": [');

        try {
            $repository = new JsonPromoCodeRepository($path);
            $this->expectException(InvalidCatalogException::class);
            $repository->warmup();
        } finally {
            unlink($path);
        }
    }

    /**
     * @dataProvider invalidPromoCodes
     *
     * @param list<array<string, mixed>> $rows
     */
    public function testRejectsInvalidPromoCodes(array $rows): void
    {
        $path = $this->writeTemp(['promo_codes' => $rows]);

        try {
            $this->assertInvalidFile($path);
        } finally {
            unlink($path);
        }
    }

    /**
     * @return array<string, array{list<array<string, mixed>>}>
     */
    public static function invalidPromoCodes(): array
    {
        $valid = [
            'code' => 'SPORT5',
            'percent' => 5,
            'valid_from' => '2025-01-01',
            'valid_to' => '2027-12-31',
            'min_total' => 3000,
        ];

        return [
            'percent above 100' => [[array_merge($valid, ['percent' => 101])]],
            'negative percent' => [[array_merge($valid, ['percent' => -1])]],
            'duplicate codes' => [[
                $valid,
                array_merge($valid, ['code' => 'sport5']),
            ]],
            'negative min total' => [[array_merge($valid, ['min_total' => -1])]],
            'starts after end' => [[array_merge($valid, ['valid_from' => '2027-12-31', 'valid_to' => '2025-01-01'])]],
            'bad date' => [[array_merge($valid, ['valid_from' => '2025-13-01'])]],
            'missing code' => [[array_diff_key($valid, ['code' => true])]],
        ];
    }

    private function promoCode(): PromoCode
    {
        return new PromoCode('SPORT5', 5, '2025-01-01', '2027-12-31', 3000);
    }

    private function assertInvalidFile(string $path): void
    {
        try {
            (new JsonPromoCodeRepository($path))->find('SPORT5');
        } catch (InvalidCatalogException $exception) {
            self::assertNotSame('', $exception->getMessage());

            return;
        }

        self::fail('Expected InvalidCatalogException');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function writeTemp(array $data): string
    {
        $path = tempnam(sys_get_temp_dir(), 'promo');
        self::assertNotFalse($path);
        file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $path;
    }

    private function dataPath(string $file): string
    {
        return dirname(__DIR__, 2) . '/data/' . $file;
    }
}
