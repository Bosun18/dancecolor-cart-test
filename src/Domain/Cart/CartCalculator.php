<?php

declare(strict_types=1);

namespace App\Domain\Cart;

use App\Domain\Catalog\CategoryTree;
use App\Domain\Catalog\Catalog;
use App\Domain\Catalog\PromotionResolver;
use App\Domain\Exception\PromoCodeException;
use App\Domain\Exception\UnknownProductException;
use App\Domain\Money;
use App\Domain\Promotion\PromoCode;
use App\Domain\Promotion\PromoCodeRepository;
use App\Domain\Result\CalculationResult;
use App\Domain\Result\LineResult;
use App\Domain\Result\PromoCodeResult;
use App\Domain\Result\PromotionResult;
use App\Domain\Rules\Rules;
use DateTimeImmutable;
use DateTimeZone;

final class CartCalculator
{
    private const BUYER_DISCOUNT_PERCENT = 5;
    private const TIMEZONE = 'Europe/Moscow';

    private readonly PromotionResolver $promotionResolver;
    private readonly GiftAndDelivery $giftAndDelivery;
    private readonly PaymentSplitter $paymentSplitter;

    public function __construct(
        private readonly Catalog $catalog,
        private readonly Rules $rules,
        private readonly PromoCodeRepository $promoCodeRepository,
    ) {
        $tree = CategoryTree::fromCategories($this->catalog->categories());
        $this->promotionResolver = new PromotionResolver($tree, $this->catalog->promotions());
        $this->giftAndDelivery = new GiftAndDelivery();
        $this->paymentSplitter = new PaymentSplitter();
    }

    /**
     * @param list<CartLine> $lines
     */
    public function calculate(
        array $lines,
        Customer $customer,
        ?string $promoCode,
        DeliveryMethod $delivery,
        DateTimeImmutable $now,
    ): CalculationResult {
        $products = $this->resolveProducts($lines);
        $code = $this->resolvePromoCode($promoCode, $now);

        $drafts = [];
        $subtotal = 0;
        $goodsBeforePromo = 0;

        foreach ($products as [$product, $quantity]) {
            $baseAmount = $product->price * $quantity;
            $buyerDiscount = $customer->registered
                ? Money::applyPercent($baseAmount, self::BUYER_DISCOUNT_PERCENT)
                : 0;
            $afterBuyer = $baseAmount - $buyerDiscount;

            $promotion = $this->promotionResolver->resolve($product, $now);
            $promotionDiscount = $promotion === null ? 0 : Money::applyPercent($afterBuyer, $promotion->percent);
            $afterPromotion = $afterBuyer - $promotionDiscount;

            $subtotal += $baseAmount;
            $goodsBeforePromo += $afterPromotion;

            $drafts[] = [
                'product' => $product,
                'quantity' => $quantity,
                'base' => $baseAmount,
                'buyerDiscount' => $buyerDiscount,
                'promotion' => $promotion,
                'promotionDiscount' => $promotionDiscount,
                'afterPromotion' => $afterPromotion,
            ];
        }

        if ($code !== null && $goodsBeforePromo < $code->minTotal) {
            throw PromoCodeException::minAmount($code->minTotal, $goodsBeforePromo);
        }

        $lineResults = [];
        $goodsTotal = 0;
        $promoCodeDiscountTotal = 0;

        foreach ($drafts as $draft) {
            $codeDiscount = $code === null ? 0 : Money::applyPercent($draft['afterPromotion'], $code->percent);
            $amount = $draft['afterPromotion'] - $codeDiscount;
            $goodsTotal += $amount;
            $promoCodeDiscountTotal += $codeDiscount;

            $promotion = $draft['promotion'];

            $lineResults[] = new LineResult(
                productId: $draft['product']->id,
                name: $draft['product']->name,
                quantity: $draft['quantity'],
                unitPrice: $draft['product']->price,
                baseAmount: $draft['base'],
                buyerDiscount: $draft['buyerDiscount'],
                promotion: $promotion === null ? null : new PromotionResult(
                    id: $promotion->id,
                    name: $promotion->name,
                    categoryId: $promotion->categoryId,
                    percent: $promotion->percent,
                    discount: $draft['promotionDiscount'],
                ),
                promoCodeDiscount: $codeDiscount,
                amount: $amount,
                legalEntityId: $draft['product']->legalEntityId,
            );
        }

        $gift = $this->giftAndDelivery->gift($goodsTotal, $this->rules);
        $deliveryResult = $this->giftAndDelivery->delivery($goodsTotal, $delivery, $this->rules);
        $payments = $this->paymentSplitter->split($lineResults, $deliveryResult->price, $this->rules);

        return new CalculationResult(
            lines: $lineResults,
            subtotal: $subtotal,
            discountTotal: $subtotal - $goodsTotal,
            goodsTotal: $goodsTotal,
            promoCode: $code === null
                ? null
                : new PromoCodeResult($code->code, $code->percent, $promoCodeDiscountTotal),
            gift: $gift,
            delivery: $deliveryResult,
            total: $goodsTotal + $deliveryResult->price,
            payments: $payments,
        );
    }

    /**
     * @param list<CartLine> $lines
     *
     * @return list<array{\App\Domain\Catalog\Product, int}>
     */
    private function resolveProducts(array $lines): array
    {
        $products = [];
        $positions = [];
        $unknown = [];

        foreach ($lines as $line) {
            $product = $this->catalog->product($line->productId);
            if ($product === null) {
                $unknown[] = $line->productId;

                continue;
            }

            if (isset($positions[$line->productId])) {
                $products[$positions[$line->productId]][1] += $line->quantity;

                continue;
            }

            $positions[$line->productId] = count($products);
            $products[] = [$product, $line->quantity];
        }

        if ($unknown !== []) {
            throw new UnknownProductException($unknown);
        }

        return $products;
    }

    private function resolvePromoCode(?string $promoCode, DateTimeImmutable $now): ?PromoCode
    {
        $normalized = $promoCode === null ? '' : PromoCode::normalize($promoCode);
        if ($normalized === '') {
            return null;
        }

        $code = $this->promoCodeRepository->find($normalized);
        if ($code === null) {
            throw PromoCodeException::notFound();
        }

        $today = $now->setTimezone(new DateTimeZone(self::TIMEZONE))->format('Y-m-d');
        if ($today < $code->validFrom) {
            throw PromoCodeException::notStarted();
        }

        if (!$code->isValidOn($today)) {
            throw PromoCodeException::expired();
        }

        return $code;
    }
}
