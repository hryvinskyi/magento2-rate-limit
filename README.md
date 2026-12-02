# Rate Limit for Magento 2

Bounds how much of something a subject may do in a window of time. A module asks the limiter for an allowance per bucket and subject, and the counters live in the platform's cache, so no table is needed. The subject (a client address, an order number) is hashed before it reaches the cache and is never stored, logged or shown.

## What it does for a store

- **An allowance per bucket and subject.** A request is granted as much as the subject has left, and what was granted is counted. A limit of 0 is no limit.
- **Two policies.** The *fixed window* counts what was granted in the window the clock is in. The *sliding window* also weighs the previous window by the share of it still inside the last `windowSeconds` seconds, so a subject cannot spend its allowance at the end of one window and again at the start of the next.
- **Windows counted from the epoch.** A window is the stretch of `windowSeconds` seconds the clock is in, counted from the epoch, the same for every subject.
- **A decision.** The rule limiter answers with what was granted, what is left, and how many seconds to wait before one more would be granted, which is the value a `Retry-After` header needs.
- **Fails open.** When the cache cannot be read or written, or the clock cannot tell the time, everything asked for is granted, and one warning for each bucket in the process names the bucket (never the subject). A limiter that failed closed would turn a cache outage into an outage of whatever it guards.
- **A client key for addresses.** An IPv4 address keys as itself, an IPv4 address mapped into IPv6 as that IPv4 address, and an IPv6 address as its /64 network (`2001:db8:1:2::/64`), because one IPv6 subscriber is usually given a whole /64. Anything that is not an IP address keys as it is.
- **The clock comes from `hryvinskyi/magento2-clock`.** The window is read from the UTC instant (`UtcClockInterface`), not from a store's clock, so it needs no store. The module keeps no clock of its own, so a test that sets the time of that package sets the window here too.

## Requirements

- Magento Open Source or Adobe Commerce, PHP 8.1 – 8.5 (the range `composer.json` allows).
- `hryvinskyi/magento2-clock` ^1.0 and `psr/log`.

## Installation

Run from the Magento root.

```bash
composer require hryvinskyi/magento2-rate-limit
bin/magento module:enable Hryvinskyi_Clock Hryvinskyi_RateLimit
bin/magento setup:upgrade
bin/magento setup:di:compile  # production mode only
bin/magento cache:flush
```

The module has no settings and creates no table. Nothing changes in the store until another module asks for a limit.

## Using the limiter

There are two ways in. `RuleRateLimiterInterface` takes a rule and answers with a decision; use it for new code. `RateLimiterInterface` is the fixed-window allowance of 1.0, answered with a number or a yes/no.

### A rule and a decision

Inject the rule limiter, the rule factory and the client key:

```php
use Hryvinskyi\RateLimit\Api\ClientAddressKeyInterface;
use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;
use Hryvinskyi\RateLimit\Api\RateLimitRuleFactoryInterface;
use Hryvinskyi\RateLimit\Api\RuleRateLimiterInterface;

public function __construct(
    private readonly RuleRateLimiterInterface $limiter,
    private readonly RateLimitRuleFactoryInterface $rules,
    private readonly ClientAddressKeyInterface $addressKeys
) {
}

// Ten reports a minute for each client, over a sliding window.
$rule = $this->rules->create(RateLimitRuleInterface::SLIDING_WINDOW, 'report', 10, 60);
$decision = $this->limiter->consume($rule, $this->addressKeys->of($clientAddress));

if ($decision->getGranted() === 0) {
    // Answer 429; getRetryAfter() is the number of seconds for the Retry-After header.
}
```

- `consume($rule, $subject, $requested = 1)` grants as many of `$requested` as the rule leaves the subject and counts them.
- A request of 0 counts nothing and reports what a request would face: what is left and how long to wait.
- `getRemaining()` is `null` when nothing was counted: the rule has no limit, or the counters or the clock failed and the request was let through. `getRetryAfter()` is then 0.
- `getRetryAfter()` is above 0 only when `getRemaining()` is 0. It is the number of seconds after which, with no other hit, one more would be granted.

A rule is valid by construction. `RateLimitRuleFactoryInterface::create()` throws `\InvalidArgumentException` for:

| Value | Accepted |
|---|---|
| policy code and bucket | a lower-case letter followed by up to 31 lower-case letters, digits or underscores (`RateLimitRuleInterface::CODE_PATTERN`) |
| limit | 0 to 999999999999999999 (`RateLimitRuleInterface::MAX_LIMIT`, the largest count a counter stores); 0 is no limit |
| window | 1 to 2147483647 seconds (`RateLimitRuleInterface::MAX_WINDOW_SECONDS`) |

`consume()` throws `\InvalidArgumentException` for a negative request and for a policy code no policy in the pool answers. The built-in codes are `RateLimitRuleInterface::FIXED_WINDOW` (`fixed_window`) and `RateLimitRuleInterface::SLIDING_WINDOW` (`sliding_window`).

### The fixed-window allowance

```php
use Hryvinskyi\RateLimit\Api\ClientAddressKeyInterface;
use Hryvinskyi\RateLimit\Api\RateLimiterInterface;

public function __construct(
    private readonly RateLimiterInterface $allowances,
    private readonly ClientAddressKeyInterface $addressKeys
) {
}

// Ten reports a minute for each client: refuse the eleventh.
$allowed = $this->allowances->hit('report', $this->addressKeys->of($clientAddress), 10, 60);

// A batch of five against an allowance of four, two of which are used: two are granted.
$granted = $this->allowances->take('report', $subject, 5, 4, 60);
```

`take()` and `hit()` count with the fixed-window policy, through the rule limiter. They throw `\InvalidArgumentException` for a bucket outside its grammar, a negative request or limit, and a window shorter than one second. A request of 0 answers 0 without reading the cache.

They accept a limit and a window a rule cannot hold:

- A limit above 999999999999999999 is no limit: no count can reach it, so everything asked for is granted and nothing is counted.
- A window above 2147483647 seconds (about 68 years) is counted as a window of 2147483647 seconds. All such windows of one bucket and subject share one counter, and the counter starts again at zero on 2038-01-19, when the first window of that length ends.

## Stored data

| Where | What |
|---|---|
| default cache frontend, key `HRYVINSKYI_RATE_LIMIT_<BUCKET>_<windowSeconds>_<window>_<hash>` | One counter per bucket, window length, window and subject. The key holds a hash of the subject made with the installation's key, and the entry holds only the count. Both policies use the same key, so they count the same hits. The fixed window asks the cache to keep a counter until its window ends; the sliding window asks for the end of the next window, which still weighs it. |
| cache tag `HRYVINSKYI_RATE_LIMIT` | Carried by every counter. |

The counters go through the default cache frontend itself, not through a cache type, so switching a cache type off or cleaning one in the admin does not switch the limits off. A full flush (`bin/magento cache:flush`) removes the counters with everything else.

## Limits

- The count is approximate. Reading a counter, adding to it and saving it is not atomic, so two requests at the same moment can both read the same count, and a cache that evicts an entry forgets its count. That is enough to bound how fast a caller can make the store do work. It is not a ledger.
- A fixed window lets a subject spend an allowance at the end of one window and again at the start of the next. The sliding window does not.
- The sliding window's estimate is floored, so it is never above what was granted. A sliding window of one second spans the current second and the one before.
- A cache backend can keep an entry for less than it is asked. The platform's Redis cache backend keeps an entry for at most 30 days. There, a sliding window longer than 15 days, or a fixed window longer than 30 days, forgets a count it still needs and grants more than its limit.
- A counter written by the fixed window lives only until its own window ends. When a bucket moves from the fixed to the sliding window, the previous window weighs nothing for one window, and the wait the decision reports in that window can be longer than needed.
- The limiter trusts the subject it is given. Behind a proxy that does not pass the client address on, every visitor has the proxy's address, and so shares one allowance. Give the caller the real client address.
- Magento takes the client address from `X-Forwarded-For` when the header is present and no trusted proxy list is set, so a client can choose its own address and so its own allowance. For per-client limits to hold, the store strips or overwrites that header at its edge (the proxy or the web server).

## Registrations

| Where | What |
|---|---|
| preference `Hryvinskyi\RateLimit\Api\RuleRateLimiterInterface` | `Hryvinskyi\RateLimit\Model\RuleRateLimiter` |
| preference `Hryvinskyi\RateLimit\Api\RateLimiterInterface` | `Hryvinskyi\RateLimit\Model\CacheRateLimiter` |
| preference `Hryvinskyi\RateLimit\Api\WindowCounterStoreInterface` | `Hryvinskyi\RateLimit\Model\CacheCounterStore` |
| preference `Hryvinskyi\RateLimit\Api\RateLimitRuleFactoryInterface` | `Hryvinskyi\RateLimit\Model\Data\RateLimitRuleFactoryAdapter` |
| preference `Hryvinskyi\RateLimit\Api\RateLimitDecisionFactoryInterface` | `Hryvinskyi\RateLimit\Model\Data\RateLimitDecisionFactoryAdapter` |
| preference `Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface` | `Hryvinskyi\RateLimit\Model\Data\RateLimitRule` |
| preference `Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterface` | `Hryvinskyi\RateLimit\Model\Data\RateLimitDecision` |
| preference `Hryvinskyi\RateLimit\Api\ClientAddressKeyInterface` | `Hryvinskyi\RateLimit\Model\ClientAddressKey` |
| argument `policies` of `Hryvinskyi\RateLimit\Model\RuleRateLimiter` | `fixed_window` → `Model\Policy\FixedWindowPolicy`, `sliding_window` → `Model\Policy\SlidingWindowPolicy` |

The module registers no route, command, cron job, event or plugin.

## Extension points

Every interface under `Api/` is `@api`.

### Add a policy

Implement `Hryvinskyi\RateLimit\Api\RateLimitPolicyInterface` and add it to the pool under its code, in your module's global `etc/di.xml`. The code follows the rule's code grammar, and a rule names it as its policy.

```xml
<type name="Hryvinskyi\RateLimit\Model\RuleRateLimiter">
    <arguments>
        <argument name="policies" xsi:type="array">
            <item name="token_bucket" xsi:type="object">Vendor\Module\Model\Policy\TokenBucketPolicy</item>
        </argument>
    </arguments>
</type>
```

The rule limiter calls a policy only with a request of 0 or more and a limit of 1 or more; a request of 0 counts nothing. Any `\Exception` a policy throws is taken for a failure of the counters: the request is let through and the bucket's warning is logged. Create decisions through `Hryvinskyi\RateLimit\Api\RateLimitDecisionFactoryInterface`. A pool key outside the code grammar, or an item that is not a policy, makes the limiter refuse to be built.

Add to the pool only in a global `etc/di.xml`. An area `di.xml` (`etc/frontend/di.xml`, `etc/webapi_rest/di.xml`, …) that names `policies` replaces the whole list in that area instead of adding to it: the built-in policies would be gone there, and every rule that names one of them, `take()` and `hit()` included, would be refused.

### Keep the counters elsewhere

Both ways in count through `Hryvinskyi\RateLimit\Api\WindowCounterStoreInterface`. To keep the counters in another store, replace that one preference in your module's `di.xml`:

```xml
<preference for="Hryvinskyi\RateLimit\Api\WindowCounterStoreInterface" type="Vendor\Module\Model\SharedCounterStore"/>
```

A store never keeps or logs the subject itself, and may fail by throwing any `\Exception`. The policies read a counter with `count()`, decide, then call `add()` with the count they read (`$counted`) and the amount granted. A store that cannot add atomically saves `$counted + $amount`. A store that can adds `$amount` to what it holds and may ignore `$counted`, so it loses no addition. Either way the limit stays approximate: two requests at the same moment can both be granted the last unit.

## Versioning

The package follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html). What changed in each version, and what a caller of an earlier one must know, is in [CHANGELOG.md](CHANGELOG.md).

## Tests

- Unit: `vendor/bin/phpunit -c app/code/Hryvinskyi/RateLimit/phpunit.xml.dist`, run from the Magento root.
- Integration: the platform's harness in `dev/tests/integration`, one run at a time against its database. `cd dev/tests/integration && php -d memory_limit=4G ../../../vendor/bin/phpunit -c phpunit.xml ../../../app/code/Hryvinskyi/RateLimit/Test/Integration`. After a change to `etc/di.xml`, clear the sandbox's cache (`dev/tests/integration/tmp/sandbox-*/var/cache`) first, or the run keeps the old wiring.
- Static analysis: PHPStan 2.x at level 10 with the package's `phpstan.neon.dist` (`phpstan analyse -c app/code/Hryvinskyi/RateLimit/phpstan.neon.dist --level=10`, after `bin/magento setup:di:compile`, because the configuration reads the generated factories), and `vendor/bin/phpcs --standard=app/code/Hryvinskyi/RateLimit/phpcs.xml.dist app/code/Hryvinskyi/RateLimit`.
