<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Api;

use Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterface;
use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;

/**
 * How the hits counted in windows become a decision
 *
 * A policy is one entry of the rule limiter's pool, keyed by its code in `di.xml`; the item's name is the policy
 * code, in the rule's code grammar. Another module adds a policy by adding an item to that pool in its global
 * `etc/di.xml`. An area `di.xml` (`etc/frontend/di.xml`, `etc/webapi_rest/di.xml`, …) that names the pool replaces
 * the whole list in that area instead of adding to it, so the built-in policies would be gone there, and every rule
 * that names one of them would be refused.
 *
 * @api
 */
interface RateLimitPolicyInterface
{
    /**
     * Grant as many of `$requested` as the policy leaves the subject at `$now`, count what was granted, and decide
     *
     * Called only with `$requested >= 0` and a rule whose limit is 1 or more. A request of 0 counts nothing.
     *
     * @param RateLimitRuleInterface $rule
     * @param string $subject
     * @param int $now Unix seconds
     * @param int $requested
     * @return RateLimitDecisionInterface
     * @throws \Exception whatever the counters throw; the caller fails open
     * @phpstan-impure
     */
    public function take(
        RateLimitRuleInterface $rule,
        string $subject,
        int $now,
        int $requested
    ): RateLimitDecisionInterface;
}
