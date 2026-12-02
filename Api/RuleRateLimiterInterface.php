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
 * Bounds how much of something a subject may do, by the policy its rule names
 *
 * It grants as many of a request as the rule's policy leaves the subject, and counts them. A limit of 0 grants
 * everything and counts nothing. A request of 0 counts nothing and reports what a request would face. When the
 * counters or the clock fail, everything asked for is granted, `remaining` is null, and one warning for each bucket
 * in the process names the bucket, never the subject. The subject is never stored, logged or shown.
 *
 * @api
 */
interface RuleRateLimiterInterface
{
    /**
     * Grant as many of `$requested` as the rule leaves the subject, count them, and decide
     *
     * @param RateLimitRuleInterface $rule
     * @param string $subject whom it is counted for
     * @param int $requested 0 or more
     * @return RateLimitDecisionInterface
     * @throws \InvalidArgumentException for a negative request, or a rule whose policy code no policy answers
     * @phpstan-impure
     */
    public function consume(
        RateLimitRuleInterface $rule,
        string $subject,
        int $requested = 1
    ): RateLimitDecisionInterface;
}
