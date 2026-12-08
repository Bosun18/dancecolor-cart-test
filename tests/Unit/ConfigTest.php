<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Http\ErrorHandler;
use PHPUnit\Framework\TestCase;
use yii\web\JsonParser;
use yii\web\Response;

final class ConfigTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $config;

    protected function setUp(): void
    {
        $this->config = require dirname(__DIR__, 2) . '/config/web.php';
    }

    public function testJsonApiIsConfigured(): void
    {
        self::assertSame(Response::FORMAT_JSON, $this->config['components']['response']['format']);
        self::assertSame(JsonParser::class, $this->config['components']['request']['parsers']['application/json']);
        self::assertFalse($this->config['components']['request']['enableCsrfValidation']);
        self::assertSame(ErrorHandler::class, $this->config['components']['errorHandler']['class']);
        self::assertSame('App\Http\Controllers', $this->config['controllerNamespace']);
        self::assertSame('Europe/Moscow', $this->config['timeZone']);
    }

    public function testCartRouteIsDeclared(): void
    {
        self::assertSame('cart/calculate', $this->config['components']['urlManager']['rules']['api/cart/calculate']);
    }
}
