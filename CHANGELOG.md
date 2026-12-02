# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.0] - 2026-12-02

### Added
- `Api\RuleRateLimiterInterface` (`@api`): `consume($rule, $subject, $requested = 1)` grants as much of a request as
  the rule's policy leaves the subject, counts it, and answers with a decision. A request of 0 counts nothing and
  reports what a request would face.
- `Api\Data\RateLimitRuleInterface` (`@api`), valid by construction, created through
  `Api\RateLimitRuleFactoryInterface`: a policy code, a bucket, a limit from 0 to 999999999999999999 and a window from
  1 to 2147483647 seconds. The constants `FIXED_WINDOW`, `SLIDING_WINDOW`, `CODE_PATTERN`, `MAX_LIMIT` and
  `MAX_WINDOW_SECONDS` hold the codes and the bounds.
- `Api\Data\RateLimitDecisionInterface` (`@api`), created through `Api\RateLimitDecisionFactoryInterface`: what was
  granted, what is left (`null` when nothing was counted) and the seconds to wait before one more would be granted.
- The sliding-window policy (`sliding_window`): the previous window's count, weighted by the share of it still inside
  the sliding window, plus the current window's count. It reads the same counters as the fixed window.
- `Api\RateLimitPolicyInterface` (`@api`) and the `policies` pool of `Model\RuleRateLimiter`: another module adds a
  policy by adding an item under its code in its global `etc/di.xml`.
- `Api\WindowCounterStoreInterface` (`@api`) and `Model\CacheCounterStore`, the counters in the default cache frontend.
  Replacing that one preference moves the counters of both interfaces.

### Changed
- `RateLimiterInterface::take()` and `hit()` count through the rule limiter with the fixed-window policy. Their
  answers, the cache keys and the counters are those of 1.0.0, so counts carry over the upgrade, with two exceptions:
  - a limit above 999999999999999999 is no limit: everything asked for is granted, as in 1.0.0, but nothing is counted;
  - a window above 2147483647 seconds is counted as a window of 2147483647 seconds. Its 1.0.0 counters do not carry
    over, all such windows of one bucket and subject share one counter, and that counter starts again at zero on
    2038-01-19.
- The messages of the `\InvalidArgumentException` that `take()` and `hit()` throw changed; the class is the same.
  A negative limit or a window under one second: "A rate limit is from 0 to 999999999999999999, its window from one
  second to 2147483647 seconds." A negative request: "A rate limit request is 0 or more."
- `Model\CacheRateLimiter`, which is not `@api`, takes `Api\RuleRateLimiterInterface` and
  `Api\RateLimitRuleFactoryInterface`. A virtual type or a subclass that passes it `cache`, `encryptor`, `clock` or
  `logger` must pass them to `Model\CacheCounterStore` and `Model\RuleRateLimiter` instead.
  `CacheRateLimiter::CACHE_TAG` stays, equal to `CacheCounterStore::CACHE_TAG`.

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
