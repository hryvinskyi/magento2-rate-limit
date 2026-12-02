<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Model\Policy;

use Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterface;
use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;
use Hryvinskyi\RateLimit\Api\RateLimitDecisionFactoryInterface;
use Hryvinskyi\RateLimit\Api\RateLimitPolicyInterface;
use Hryvinskyi\RateLimit\Api\WindowCounterStoreInterface;

/**
 * The fixed window: what a subject has used is what it was granted in the window the instant is in
 *
 * Windows are counted from the epoch, so every subject's window starts and ends at the same instants. A counter lives
 * until its window ends, and a subject that has nothing left waits for that end.
 */
class FixedWindowPolicy implements RateLimitPolicyInterface
{
    /**
     * @param WindowCounterStoreInterface $counters
     * @param RateLimitDecisionFactoryInterface $decisions
     */
    public function __construct(
        private readonly WindowCounterStoreInterface $counters,
        private readonly RateLimitDecisionFactoryInterface $decisions
    ) {
    }

    /**
     * @inheritDoc
     */
    public function take(
        RateLimitRuleInterface $rule,
        string $subject,
        int $now,
        int $requested
    ): RateLimitDecisionInterface {
        $bucket = $rule->getBucket();
        $limit = $rule->getLimit();
        $windowSeconds = $rule->getWindowSeconds();
        $window = intdiv($now, $windowSeconds);
        $untilEnd = ($window + 1) * $windowSeconds - $now;

        $used = $this->counters->count($bucket, $subject, $windowSeconds, $window);
        $granted = max(0, min($requested, $limit - $used));
        if ($granted > 0) {
            $this->counters->add($bucket, $subject, $windowSeconds, $window, $used, $granted, $untilEnd);
        }
        $remaining = max(0, $limit - $used - $granted);

        return $this->decisions->create($granted, $remaining, $remaining >= 1 ? 0 : $untilEnd);
    }
}
