<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\InvalidCatalogException;
use App\Domain\Rules\JsonRulesRepository;
use App\Domain\Rules\Rules;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    public function testLoadsDemoRules(): void
    {
        $rules = (new JsonRulesRepository($this->dataPath()))->get();

        self::assertSame(['le-1', 'le-2'], $rules->legalEntityIds());
        self::assertSame('ООО «ДансКолор Спорт»', $rules->legalEntityName('le-1'));
        self::assertSame('gift-shaker', $rules->giftId);
        self::assertSame('Шейкер-подарок 600 мл', $rules->giftName);
        self::assertSame(5000, $rules->threshold);
        self::assertSame(300, $rules->courierCost);
        self::assertSame(500, $rules->expressCost);
    }

    public function testRejectsBrokenJson(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rules');
        self::assertNotFalse($path);
        file_put_contents($path, '{');

        try {
            $this->assertInvalid(fn () => (new JsonRulesRepository($path))->get());
        } finally {
            unlink($path);
        }
    }

    public function testRejectsDuplicateLegalEntity(): void
    {
        $data = $this->rulesData();
        $data['legal_entities'][] = $data['legal_entities'][0];

        $this->assertInvalid(fn () => Rules::fromArray($data));
    }

    /**
     * @dataProvider invalidThresholds
     */
    public function testRejectsInvalidThreshold(mixed $threshold, bool $present): void
    {
        $data = $this->rulesData();
        if ($present) {
            $data['threshold'] = $threshold;
        } else {
            unset($data['threshold']);
        }

        $this->assertInvalid(fn () => Rules::fromArray($data));
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function invalidThresholds(): array
    {
        return [
            'missing' => [null, false],
            'negative' => [-1, true],
            'float' => [5000.0, true],
            'string' => ['5000', true],
        ];
    }

    public function testRejectsNegativeCourierCost(): void
    {
        $data = $this->rulesData();
        $data['delivery']['courier'] = -1;

        $this->assertInvalid(fn () => Rules::fromArray($data));
    }

    /**
     * @dataProvider nonPositiveExpressCosts
     */
    public function testRejectsNonPositiveExpressCost(int $cost): void
    {
        $data = $this->rulesData();
        $data['delivery']['express'] = $cost;

        $this->assertInvalid(fn () => Rules::fromArray($data));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function nonPositiveExpressCosts(): array
    {
        return [
            'zero' => [0],
            'negative' => [-100],
        ];
    }

    public function testRejectsMissingGift(): void
    {
        $data = $this->rulesData();
        unset($data['gift']);

        $this->assertInvalid(fn () => Rules::fromArray($data));
    }

    /**
     * @return array<string, mixed>
     */
    private function rulesData(): array
    {
        $contents = file_get_contents($this->dataPath());
        self::assertNotFalse($contents);

        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function dataPath(): string
    {
        return dirname(__DIR__, 2) . '/data/rules.json';
    }

    private function assertInvalid(callable $callback): void
    {
        try {
            $callback();
        } catch (InvalidCatalogException $exception) {
            self::assertNotSame('', $exception->getMessage());

            return;
        }

        self::fail('Expected InvalidCatalogException');
    }
}
