# Changelog

## v1.0.0 - 2026-12-18

Initial public release.

- Plain PHP 8.2+ client, zero dependencies
- Laravel auto-discovery: service provider, facade, publishable config
- Methods: `rates()`, `rate()`, `currency()`, `convert()`, `convertAmount()`, `status()`, `enabledCurrencies()`, `lastUpdatedAt()`
- Smart caching: TTL freshness, ETag/304 revalidation, stale-on-error failover
- Typed exceptions: `ApiException`, `RateLimitException`, `ConnectionException`
- Forward-compatible license key header support
