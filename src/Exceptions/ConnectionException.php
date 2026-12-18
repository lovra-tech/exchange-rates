<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Exceptions;

/**
 * Network-level failure: DNS, TLS, timeout, unreachable host.
 */
final class ConnectionException extends ExchangeRatesException
{
}
