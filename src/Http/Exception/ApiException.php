<?php

declare(strict_types=1);

namespace App\Http\Exception;

use yii\web\HttpException;

/**
 * HTTP error with a machine-readable code and optional validation details.
 */
final class ApiException extends HttpException
{
    public readonly string $errorCode;

    /** @var array<string, mixed> */
    public readonly array $details;

    /**
     * @param array<string, mixed> $details
     */
    public function __construct(int $status, string $errorCode, string $message, array $details = [])
    {
        parent::__construct($status, $message);
        $this->errorCode = $errorCode;
        $this->details = $details;
    }
}
