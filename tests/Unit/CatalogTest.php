<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Catalog\Catalog;
use App\Domain\Catalog\CategoryPromotion;
use App\Domain\Catalog\JsonCatalogRepository;
use App\Domain\Exception\InvalidCatalogException;
use App\Domain\Rules\JsonRulesRepository;
use App\Domain\Rules\Rules;
use PHPUnit\Framework\TestCase;

final class CatalogTest extends TestCase
{
    private Rules $rules;

    protected function setUp(): void
    {
        $this->rules = Rules::fromArray($this->readJson('rules.json'));
    }

    public function testLoadsDemoCatalog(): void
    {
        $catalog = $this->loadDemoCatalog();

        self::assertCount(3, $catalog->products());
        self::assertCount(5, $catalog->categories());
        self::assertCount(2, $catalog->promotions());

        $whey = $catalog->product('p-whey-900');
        self::assertNotNull($whey);
        self::assertSame('Whey Protein 900 г', $whey->name);
        self::assertSame(1990, $whey->price);
        self::assertSame('le-1', $whey->legalEntityId);
        self::assertSame(['cat-protein'], $whey->categoryIds);

        $shaker = $catalog->product('p-shaker-600');
        self::assertNotNull($shaker);
        self::assertSame(['cat-shakers'], $shaker->categoryIds);

        $hidden = $catalog->category('cat-shakers');
        self::assertNotNull($hidden);
        self::assertTrue($hidden->hidden);

        $protein = $catalog->category('cat-protein');
        self::assertNotNull($protein);
        self::assertFalse($protein->hidden);
        self::assertSame('cat-sport', $protein->parentId);

        self::assertSame(10, $this->promotionFor($catalog, 'cat-protein')->percent);
        self::assertSame(15, $this->promotionFor($catalog, 'cat-bcaa')->percent);

        self::assertFalse($catalog->hasProduct($this->rules->giftId));
    }

    public function testRejectsBrokenJson(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'catalog');
        self::assertNotFalse($path);
        file_put_contents($path, '{"categories": [');

        try {
            $this->assertInvalid(fn () => (new JsonCatalogRepository($path, $this->rules))->get());
        } finally {
            unlink($path);
        }
    }

    public function testRejectsDuplicateCategoryId(): void
    {
        $data = $this->catalogData();
        $data['categories'][] = [
            'id' => 'cat-protein',
            'name' => 'Дубль',
            'parent_id' => null,
            'hidden' => false,
        ];

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    public function testRejectsDuplicateProductId(): void
    {
        $data = $this->catalogData();
        $data['products'][] = [
            'id' => 'p-whey-900',
            'name' => 'Дубль',
            'price' => 100,
            'category_ids' => ['cat-protein'],
            'legal_entity_id' => 'le-1',
        ];

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    public function testRejectsUnknownParent(): void
    {
        $data = $this->catalogData();
        $data['categories'][1]['parent_id'] = 'cat-missing';

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    public function testRejectsCategoryCycle(): void
    {
        $data = $this->catalogData();
        $data['categories'][0]['parent_id'] = 'cat-protein';

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    public function testRejectsUnknownProductCategory(): void
    {
        $data = $this->catalogData();
        $data['products'][0]['category_ids'] = ['cat-missing'];

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    public function testRejectsUnknownLegalEntity(): void
    {
        $data = $this->catalogData();
        $data['products'][0]['legal_entity_id'] = 'le-9';

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    /**
     * @dataProvider nonPositivePrices
     */
    public function testRejectsNonPositivePrice(int $price): void
    {
        $data = $this->catalogData();
        $data['products'][0]['price'] = $price;

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function nonPositivePrices(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
        ];
    }

    public function testRejectsPromotionWithoutName(): void
    {
        $data = $this->catalogData();
        unset($data['promotions'][0]['name']);

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    public function testRejectsPromotionWithEmptyName(): void
    {
        $data = $this->catalogData();
        $data['promotions'][0]['name'] = '';

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    public function testRejectsSecondPromotionForCategory(): void
    {
        $data = $this->catalogData();
        $data['promotions'][] = [
            'id' => 'promo-protein-2',
            'category_id' => 'cat-protein',
            'percent' => 5,
            'valid_from' => '2025-01-01',
            'valid_to' => '2027-12-31',
        ];

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    public function testRejectsDuplicatePromotionId(): void
    {
        $data = $this->catalogData();
        $data['promotions'][] = [
            'id' => 'promo-protein',
            'category_id' => 'cat-merch',
            'percent' => 5,
            'valid_from' => '2025-01-01',
            'valid_to' => '2027-12-31',
        ];

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    /**
     * @dataProvider invalidPercents
     */
    public function testRejectsPromotionPercentOutOfRange(int $percent): void
    {
        $data = $this->catalogData();
        $data['promotions'][0]['percent'] = $percent;

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidPercents(): array
    {
        return [
            'negative' => [-1],
            'above hundred' => [101],
            'far above hundred' => [150],
        ];
    }

    /**
     * @dataProvider invalidPromotionDates
     */
    public function testRejectsInvalidPromotionDates(string $from, string $to): void
    {
        $data = $this->catalogData();
        $data['promotions'][0]['valid_from'] = $from;
        $data['promotions'][0]['valid_to'] = $to;

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidPromotionDates(): array
    {
        return [
            'starts after end' => ['2027-12-31', '2025-01-01'],
            'bad month' => ['2025-13-01', '2027-12-31'],
            'not a date' => ['2025-01-01', 'нет даты'],
        ];
    }

    public function testRejectsGiftInProducts(): void
    {
        $data = $this->catalogData();
        $data['products'][] = [
            'id' => $this->rules->giftId,
            'name' => 'Подарок',
            'price' => 1,
            'category_ids' => ['cat-sport'],
            'legal_entity_id' => 'le-1',
        ];

        $this->assertInvalid(fn () => Catalog::fromArray($data, $this->rules));
    }

    private function loadDemoCatalog(): Catalog
    {
        $rules = (new JsonRulesRepository($this->dataPath('rules.json')))->get();

        return (new JsonCatalogRepository($this->dataPath('catalog.json'), $rules))->get();
    }

    private function promotionFor(Catalog $catalog, string $categoryId): CategoryPromotion
    {
        foreach ($catalog->promotions() as $promotion) {
            if ($promotion->categoryId === $categoryId) {
                return $promotion;
            }
        }

        self::fail(sprintf('No promotion for category "%s"', $categoryId));
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogData(): array
    {
        return $this->readJson('catalog.json');
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $file): array
    {
        $contents = file_get_contents($this->dataPath($file));
        self::assertNotFalse($contents);

        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function dataPath(string $file): string
    {
        return dirname(__DIR__, 2) . '/data/' . $file;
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
