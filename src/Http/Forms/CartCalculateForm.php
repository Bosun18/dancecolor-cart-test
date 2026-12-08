<?php

declare(strict_types=1);

namespace App\Http\Forms;

use App\Domain\Cart\CartLine;
use App\Domain\Cart\DeliveryMethod;
use yii\base\Model;

/**
 * Strict request validation for the cart calculation endpoint.
 */
final class CartCalculateForm extends Model
{
    public mixed $items = null;

    public mixed $customer = null;

    public mixed $promoCode = null;

    public mixed $delivery = null;

    public function rules(): array
    {
        return [
            [['items', 'delivery'], 'required'],
            [['items'], 'validateItems'],
            [['customer'], 'validateCustomer'],
            [['promoCode'], 'validatePromoCode'],
            [['delivery'], 'validateDelivery'],
        ];
    }

    public function validateItems(): void
    {
        if (!is_array($this->items) || !array_is_list($this->items) || $this->items === []) {
            $this->addError('items', 'items должен быть непустым списком');

            return;
        }

        foreach ($this->items as $index => $item) {
            if (!is_array($item)) {
                $this->addError("items[$index]", 'Позиция должна быть объектом');

                continue;
            }

            $productId = $item['productId'] ?? null;
            if (!is_string($productId) || $productId === '') {
                $this->addError("items[$index].productId", 'Должно быть непустой строкой');
            }

            $quantity = $item['quantity'] ?? null;
            if (!is_int($quantity) || $quantity < 1) {
                $this->addError("items[$index].quantity", 'Должно быть целым числом не меньше 1');
            }
        }
    }

    public function validateCustomer(): void
    {
        if ($this->customer === null) {
            return;
        }

        if (!is_array($this->customer)) {
            $this->addError('customer', 'Должен быть объектом');

            return;
        }

        if (!array_key_exists('registered', $this->customer)) {
            $this->addError('customer.registered', 'Обязательное поле');

            return;
        }

        if (!is_bool($this->customer['registered'])) {
            $this->addError('customer.registered', 'Должно быть true или false');
        }
    }

    public function validatePromoCode(): void
    {
        if ($this->promoCode === null) {
            return;
        }

        if (!is_string($this->promoCode)) {
            $this->addError('promoCode', 'Должно быть строкой');
        }
    }

    public function validateDelivery(): void
    {
        if (!is_array($this->delivery)) {
            $this->addError('delivery', 'Должен быть объектом');

            return;
        }

        $method = $this->delivery['method'] ?? null;
        if (!is_string($method) || !in_array($method, ['pickup', 'courier', 'express'], true)) {
            $this->addError('delivery.method', 'Должно быть одним из pickup, courier, express');
        }
    }

    public function isRegistered(): bool
    {
        return is_array($this->customer) && ($this->customer['registered'] ?? false) === true;
    }

    public function requestedPromoCode(): ?string
    {
        if (!is_string($this->promoCode) || $this->promoCode === '') {
            return null;
        }

        return $this->promoCode;
    }

    public function deliveryMethod(): DeliveryMethod
    {
        return DeliveryMethod::from($this->delivery['method']);
    }

    /**
     * Duplicate product ids are summed before discounts, keeping first appearance order.
     *
     * @return list<CartLine>
     */
    public function cartLines(): array
    {
        $quantities = [];
        $order = [];

        foreach ($this->items as $item) {
            $productId = $item['productId'];
            if (!isset($quantities[$productId])) {
                $quantities[$productId] = 0;
                $order[] = $productId;
            }

            $quantities[$productId] += $item['quantity'];
        }

        $lines = [];
        foreach ($order as $productId) {
            $lines[] = new CartLine($productId, $quantities[$productId]);
        }

        return $lines;
    }

    /**
     * @return array<string, string>
     */
    public function details(): array
    {
        $details = [];

        foreach ($this->getErrors() as $attribute => $messages) {
            if (isset($messages[0])) {
                $details[$attribute] = $messages[0];
            }
        }

        return $details;
    }
}
