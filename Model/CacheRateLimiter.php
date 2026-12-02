<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Model;

use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;
use Hryvinskyi\RateLimit\Api\RateLimiterInterface;
use Hryvinskyi\RateLimit\Api\RateLimitRuleFactoryInterface;
use Hryvinskyi\RateLimit\Api\RuleRateLimiterInterface;

/**
 * Allowances in fixed windows, answered by the rule limiter with the fixed-window policy
 *
 * Each call becomes a fixed-window rule, so a bucket outside the rule's grammar, a negative limit or a window under one
 * second is refused before anything else. A limit above the largest a rule holds is no limit, a rule with limit 0: no
 * count can reach it, so every request is granted in full and nothing is counted. A window above the longest a rule
 * holds is taken as the longest: until the clock passes that many seconds after the epoch, every instant lies in the
 * first window of both, so the counting is the same. A request of 0 is answered 0 without asking the limiter, so it
 * reads nothing and logs nothing. Every other request is decided by the rule limiter, which fails open, and only what
 * it granted is returned.
 */
class CacheRateLimiter implements RateLimiterInterface
{
    /**
     * The tag every counter carries in the cache
     */
    public const CACHE_TAG = CacheCounterStore::CACHE_TAG;

    /**
     * @param RuleRateLimiterInterface $limiter
     * @param RateLimitRuleFactoryInterface $rules
     */
    public function __construct(
        private readonly RuleRateLimiterInterface $limiter,
        private readonly RateLimitRuleFactoryInterface $rules
    ) {
    }

    /**
     * @inheritDoc
     */
    public function take(string $bucket, string $subject, int $requested, int $limit, int $windowSeconds): int
    {
        $rule = $this->rules->create(
            RateLimitRuleInterface::FIXED_WINDOW,
            $bucket,
            $limit > RateLimitRuleInterface::MAX_LIMIT ? 0 : $limit,
            min($windowSeconds, RateLimitRuleInterface::MAX_WINDOW_SECONDS)
        );
        if ($requested === 0) {
            return 0;
        }

        return $this->limiter->consume($rule, $subject, $requested)->getGranted();
    }

    /**
     * @inheritDoc
     */
    public function hit(string $bucket, string $subject, int $limit, int $windowSeconds): bool
    {
        return $this->take($bucket, $subject, 1, $limit, $windowSeconds) === 1;
    }
}
