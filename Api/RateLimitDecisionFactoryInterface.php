<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Api;

use Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterface;

/**
 * Creates the decision a policy reached
 *
 * @api
 */
interface RateLimitDecisionFactoryInterface
{
    /**
     * A decision that granted `$granted`, leaves `$remaining` and asks to wait `$retryAfter` seconds for one more
     *
     * @param int $granted 0 or more
     * @param int|null $remaining 0 or more; null when nothing was counted
     * @param int $retryAfter 0 or more; above 0 only when `$remaining` is 0
     * @return RateLimitDecisionInterface
     * @throws \InvalidArgumentException for a decision outside its invariants
     */
    public function create(int $granted, ?int $remaining, int $retryAfter): RateLimitDecisionInterface;
}
