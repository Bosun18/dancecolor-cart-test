<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\InvalidCatalogException;
use App\Http\ErrorHandler;
use App\Http\Exception\ApiException;
use PHPUnit\Framework\TestCase;
use Throwable;
use yii\web\BadRequestHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\NotFoundHttpException;

final class ErrorHandlerTest extends TestCase
{
    private TestableErrorHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new TestableErrorHandler();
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
        ], $this->handler->envelope($exception));
    }

    public function testApiExceptionOmitsEmptyDetails(): void
    {
        $exception = new ApiException(422, 'validation_failed', 'Некорректный запрос');

        self::assertSame([
            'error' => [
                'code' => 'validation_failed',
                'message' => 'Некорректный запрос',
            ],
        ], $this->handler->envelope($exception));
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
        ], $this->handler->envelope($exception));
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
        ], $this->handler->envelope($exception));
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
        ], $this->handler->envelope($exception));
    }

    public function testInvalidCatalogIsInternalErrorWithoutDetails(): void
    {
        $exception = new InvalidCatalogException('broken catalog');

        $envelope = $this->handler->envelope($exception);

        self::assertSame([
            'error' => [
                'code' => 'internal_error',
                'message' => 'Внутренняя ошибка сервера',
            ],
        ], $envelope);
        self::assertArrayNotHasKey('details', $envelope['error']);
    }
}

final class TestableErrorHandler extends ErrorHandler
{
    /**
     * @return array<string, mixed>
     */
    public function envelope(Throwable $exception): array
    {
        return $this->convertExceptionToArray($exception);
    }
}
