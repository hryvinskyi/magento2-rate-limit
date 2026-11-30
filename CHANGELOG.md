# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-11-30

### Added
- `Api\RateLimiterInterface` (`@api`): `take()` grants as many of a request as a subject has left in the current
  fixed window of a bucket and counts them, and `hit()` counts one. A limit of 0 is no limit. A bucket is a lower-case
  code of up to 32 characters.
- `Model\CacheRateLimiter`, the implementation: counters in the default cache frontend under a keyed hash of the
  subject, tagged `HRYVINSKYI_RATE_LIMIT`, each living until its window ends. A cache or a clock that fails grants
  everything and logs one warning for each bucket in the process that names only the bucket.
- `Api\ClientAddressKeyInterface` (`@api`) and `Model\ClientAddressKey`: an IPv6 address keys as its /64 network, an
  IPv4 address mapped into IPv6 as that IPv4 address, and anything else as itself.
- The time comes from `hryvinskyi/magento2-clock` (`Hryvinskyi\Clock\Api\UtcClockInterface`), the UTC instant, not a store's clock. The module keeps no clock of its own.
