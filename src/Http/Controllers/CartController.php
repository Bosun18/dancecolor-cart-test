<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Cart\CartCalculator;
use App\Domain\Cart\Customer;
use App\Domain\Exception\PromoCodeException;
use App\Domain\Exception\UnknownProductException;
use App\Domain\Result\CalculationResult;
use App\Domain\Result\LineResult;
use App\Domain\Result\PaymentResult;
use App\Http\Exception\ApiException;
use App\Http\Forms\CartCalculateForm;
use DateTimeImmutable;
use DateTimeZone;
use Yii;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\Controller;

final class CartController extends Controller
{
    public $enableCsrfValidation = false;

    private const TIMEZONE = 'Europe/Moscow';

    private readonly CartCalculator $calculator;

    public function __construct($id, $module, CartCalculator $calculator, $config = [])
    {
        $this->calculator = $calculator;
        parent::__construct($id, $module, $config);
    }

    public function behaviors(): array
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => ['calculate' => ['post']],
            ],
        ];
    }

    public function actionCalculate(): array
    {
        $request = Yii::$app->getRequest();
        $contentType = (string) $request->getContentType();
        $rawBody = $request->getRawBody();

        if (stripos($contentType, 'application/json') !== false) {
            $decoded = json_decode($rawBody, false);
            if (json_last_error() === JSON_ERROR_NONE && !is_object($decoded)) {
                throw new BadRequestHttpException('JSON body must be an object');
            }
        }

        $body = $request->getBodyParams();
        if (!is_array($body)) {
            throw new BadRequestHttpException('JSON body must be an object');
        }

        $form = new CartCalculateForm();
        $form->load($body, '');
        if (!$form->validate()) {
            throw new ApiException(422, 'validation_failed', 'Некорректный запрос', $form->details());
        }

        $now = new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE));

        try {
            $result = $this->calculator->calculate(
                $form->cartLines(),
                new Customer($form->isRegistered()),
                $form->requestedPromoCode(),
                $form->deliveryMethod(),
                $now,
            );
        } catch (UnknownProductException $exception) {
            throw new ApiException(
                422,
                'unknown_product',
                'Товар не найден в каталоге',
                ['productIds' => $exception->productIds],
            );
        } catch (PromoCodeException $exception) {
            throw new ApiException(
                422,
                'promo_code_invalid',
                self::promoCodeMessage($exception->reason),
                $exception->details,
            );
        }

        return $this->toResponse($result, $now);
    }

    /**
     * @return array<string, mixed>
     */
    private function toResponse(CalculationResult $result, DateTimeImmutable $now): array
    {
        return [
            'currency' => 'RUB',
            'calculatedAt' => $now->format(DATE_ATOM),
            'items' => array_map(
                static fn (LineResult $line): array => [
                    'productId' => $line->productId,
                    'name' => $line->name,
                    'quantity' => $line->quantity,
                    'unitPrice' => $line->unitPrice,
                    'baseAmount' => $line->baseAmount,
                    'buyerDiscount' => $line->buyerDiscount,
                    'promotion' => $line->promotion === null ? null : [
                        'id' => $line->promotion->id,
                        'name' => $line->promotion->name,
                        'categoryId' => $line->promotion->categoryId,
                        'percent' => $line->promotion->percent,
                        'discount' => $line->promotion->discount,
                    ],
                    'promoCodeDiscount' => $line->promoCodeDiscount,
                    'amount' => $line->amount,
                    'legalEntityId' => $line->legalEntityId,
                ],
                $result->lines,
            ),
            'subtotal' => $result->subtotal,
            'discountTotal' => $result->discountTotal,
            'goodsTotal' => $result->goodsTotal,
            'promoCode' => $result->promoCode === null ? null : [
                'code' => $result->promoCode->code,
                'percent' => $result->promoCode->percent,
                'discount' => $result->promoCode->discount,
            ],
            'gift' => $result->gift === null ? null : [
                'id' => $result->gift->id,
                'name' => $result->gift->name,
                'quantity' => $result->gift->quantity,
            ],
            'delivery' => [
                'method' => $result->delivery->method->value,
                'price' => $result->delivery->price,
                'free' => $result->delivery->free,
            ],
            'total' => $result->total,
            'payments' => array_map(
                static fn (PaymentResult $payment): array => [
                    'legalEntityId' => $payment->legalEntityId,
                    'legalEntityName' => $payment->legalEntityName,
                    'amount' => $payment->amount,
                ],
                $result->payments,
            ),
        ];
    }

    private static function promoCodeMessage(string $reason): string
    {
        return match ($reason) {
            PromoCodeException::REASON_NOT_FOUND => 'Промокод не найден',
            PromoCodeException::REASON_NOT_STARTED => 'Промокод ещё не действует',
            PromoCodeException::REASON_EXPIRED => 'Срок действия промокода истёк',
            PromoCodeException::REASON_MIN_AMOUNT => 'Не достигнута минимальная сумма заказа',
            default => 'Промокод не может быть применён',
        };
    }
}
