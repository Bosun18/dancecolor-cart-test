<?php

declare(strict_types=1);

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
