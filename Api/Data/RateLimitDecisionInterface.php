<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Api\Data;

/**
 * The answer to one request: how many were granted, how many are left, and how long to wait for one more
 *
 * `remaining` is null when nothing was counted (the rule has no limit, or the counters could not be used), and then
 * `retryAfter` is 0: a caller can tell "not counted" from "plenty left". `retryAfter` is above 0 only when `remaining`
 * is 0. No value is negative.
 *
 * @api
 */
interface RateLimitDecisionInterface
{
    /**
     * How many were granted, from 0 to the amount requested
     *
     * @return int
     */
    public function getGranted(): int;

    /**
     * How many are left after this decision; null when nothing was counted
     *
     * @return int|null
     */
    public function getRemaining(): ?int;

    /**
     * Seconds until one more would be granted; 0 when one would be granted now, or when nothing was counted
     *
     * @return int
     */
    public function getRetryAfter(): int;
}
