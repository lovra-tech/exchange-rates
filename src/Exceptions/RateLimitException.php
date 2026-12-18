<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Exceptions;

/**
 * HTTP 429 - the caller exceeded the per-minute rate limit.
 */
final class RateLimitException extends ApiException
{
    public function __construct(
        string $message = 'Rate limit exceeded. Slow down and retry shortly.',
        public readonly int $retryAfterSeconds = 60,
    ) {
        parent::__construct($message, 429, 'rate_limited');
    }
}
