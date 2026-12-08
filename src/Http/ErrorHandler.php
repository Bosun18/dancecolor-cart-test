<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Exception\InvalidCatalogException;
use App\Http\Exception\ApiException;
use Throwable;
use yii\base\InvalidRouteException;
use yii\web\BadRequestHttpException;
use yii\web\ErrorHandler as BaseErrorHandler;
use yii\web\MethodNotAllowedHttpException;
use yii\web\NotFoundHttpException;

/**
 * Keeps every HTTP error in the same JSON envelope and hides internals.
 */
final class ErrorHandler extends BaseErrorHandler
{
    private const MESSAGES = [
        'bad_request' => 'Некорректный запрос',
        'not_found' => 'Маршрут не найден',
        'method_not_allowed' => 'Метод не поддерживается',
        'internal_error' => 'Внутренняя ошибка сервера',
    ];

    /**
     * An unresolved route is a 404, not a server failure.
     */
    public function handleException($exception)
    {
        if ($exception instanceof InvalidRouteException) {
            $exception = new NotFoundHttpException($exception->getMessage(), $exception->getCode(), $exception);
        }

        parent::handleException($exception);
    }

    protected function convertExceptionToArray($exception)
    {
        if ($exception instanceof ApiException) {
            $error = [
                'code' => $exception->errorCode,
                'message' => $exception->getMessage(),
            ];

            if ($exception->details !== []) {
                $error['details'] = $exception->details;
            }

            return ['error' => $error];
        }

        $code = $this->resolveCode($exception);

        return [
            'error' => [
                'code' => $code,
                'message' => self::MESSAGES[$code],
            ],
        ];
    }

    private function resolveCode(Throwable $exception): string
    {
        if ($exception instanceof NotFoundHttpException) {
            return 'not_found';
        }

        if ($exception instanceof BadRequestHttpException) {
            return 'bad_request';
        }

        if ($exception instanceof MethodNotAllowedHttpException) {
            return 'method_not_allowed';
        }

        if ($exception instanceof InvalidCatalogException) {
            return 'internal_error';
        }

        return 'internal_error';
    }
}
