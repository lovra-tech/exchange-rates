<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Exceptions;

/**
 * The API answered with a non-success payload or HTTP error status.
 */
class ApiException extends ExchangeRatesException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 0,
        public readonly string $errorCode = '',
    ) {
        parent::__construct($message, $statusCode);
    }
}
