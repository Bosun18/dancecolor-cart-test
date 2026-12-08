<?php

declare(strict_types=1);

use App\Domain\Cart\CartCalculator;
use App\Domain\Catalog\JsonCatalogRepository;
use App\Domain\Promotion\JsonPromoCodeRepository;
use App\Domain\Rules\JsonRulesRepository;
use App\Http\ErrorHandler;
use yii\log\FileTarget;
use yii\web\JsonParser;
use yii\web\Response;

$params = require __DIR__ . '/params.php';

return [
    'id' => 'dancecolor-cart',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'App\Http\Controllers',
    'timeZone' => 'Europe/Moscow',
    'params' => $params,
    'container' => [
        'definitions' => [
            CartCalculator::class => static function () use ($params): CartCalculator {
                $dataPath = $params['dataPath'];
                $rules = (new JsonRulesRepository($dataPath . '/rules.json'))->get();
                $catalog = (new JsonCatalogRepository($dataPath . '/catalog.json', $rules))->get();
                $promoCodes = new JsonPromoCodeRepository($dataPath . '/promo-codes.json');
                $promoCodes->warmup();

                return new CartCalculator($catalog, $rules, $promoCodes);
            },
        ],
    ],
    'components' => [
        'request' => [
            'enableCsrfValidation' => false,
            'parsers' => [
                'application/json' => JsonParser::class,
            ],
        ],
        'response' => [
            'format' => Response::FORMAT_JSON,
            'charset' => 'UTF-8',
        ],
        'errorHandler' => [
            'class' => ErrorHandler::class,
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
                'api/cart/calculate' => 'cart/calculate',
            ],
        ],
        'log' => [
            'targets' => [
                [
                    'class' => FileTarget::class,
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
    ],
];
