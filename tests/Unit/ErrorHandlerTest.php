<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\InvalidCatalogException;
use App\Http\ErrorHandler;
use App\Http\Exception\ApiException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use yii\web\BadRequestHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\NotFoundHttpException;

final class ErrorHandlerTest extends TestCase
{
    private ErrorHandler $handler;

    private ReflectionMethod $convert;

    protected function setUp(): void
    {
        $this->handler = new ErrorHandler();
        $this->convert = new ReflectionMethod(ErrorHandler::class, 'convertExceptionToArray');
    }

    public function testApiExceptionKeepsNonEmptyDetails(): void
    {
        $exception = new ApiException(422, 'validation_failed', 'Некорректный запрос', [
            'items[0].quantity' => 'Должно быть целым числом не меньше 1',
        ]);

        self::assertSame(422, $exception->statusCode);
        self::assertSame([
            'error' => [
                'code' => 'validation_failed',
                'message' => 'Некорректный запрос',
                'details' => [
                    'items[0].quantity' => 'Должно быть целым числом не меньше 1',
                ],
            ],
        ], $this->convert->invoke($this->handler, $exception));
    }

    public function testApiExceptionOmitsEmptyDetails(): void
    {
        $exception = new ApiException(422, 'validation_failed', 'Некорректный запрос');

        self::assertSame([
            'error' => [
                'code' => 'validation_failed',
                'message' => 'Некорректный запрос',
            ],
        ], $this->convert->invoke($this->handler, $exception));
    }

    public function testNotFound(): void
    {
        $exception = new NotFoundHttpException('not found');

        self::assertSame(404, $exception->statusCode);
        self::assertSame([
            'error' => [
                'code' => 'not_found',
                'message' => 'Маршрут не найден',
            ],
        ], $this->convert->invoke($this->handler, $exception));
    }

    public function testBadRequest(): void
    {
        $exception = new BadRequestHttpException('bad request');

        self::assertSame(400, $exception->statusCode);
        self::assertSame([
            'error' => [
                'code' => 'bad_request',
                'message' => 'Некорректный запрос',
            ],
        ], $this->convert->invoke($this->handler, $exception));
    }

    public function testMethodNotAllowed(): void
    {
        $exception = new MethodNotAllowedHttpException('method not allowed');

        self::assertSame(405, $exception->statusCode);
        self::assertSame([
            'error' => [
                'code' => 'method_not_allowed',
                'message' => 'Метод не поддерживается',
            ],
        ], $this->convert->invoke($this->handler, $exception));
    }

    public function testInvalidCatalogIsInternalErrorWithoutDetails(): void
    {
        $exception = new InvalidCatalogException('broken catalog');

        $envelope = $this->convert->invoke($this->handler, $exception);

        self::assertSame([
            'error' => [
                'code' => 'internal_error',
                'message' => 'Внутренняя ошибка сервера',
            ],
        ], $envelope);
        self::assertArrayNotHasKey('details', $envelope['error']);
    }
}
