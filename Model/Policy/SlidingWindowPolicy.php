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
 * The sliding window: what a subject has used is an estimate over the last window's length, read from the counters
 * of fixed, epoch-aligned windows
 *
 * The estimate is the previous window's count weighted by the share of that window still inside the sliding window,
 * plus this window's count, floored: at `e` seconds into a window of `W` seconds it is
 * `floor(previous * (W - e) / W) + current`, computed in integers without forming the product, so it stays exact for
 * every count a counter holds and every window a rule accepts.
 *
 * A counter is written under the same key the fixed window uses, and the store is asked to keep it until the end of
 * the next window, because that window still weighs it. A store may keep it for less: the platform's Redis cache
 * backend keeps no entry longer than 30 days, and any cache may evict one. A count dropped early weighs nothing, so on
 * such a store a sliding window longer than half the store's longest lifetime is not exact and grants more than the
 * limit allows.
 *
 * With no hit added, the estimate never grows as time passes: the weight of the previous window only shrinks, and at
 * a window's end the current count moves to the previous place with a weight of one. So the wait before one more is
 * granted is found by a binary search over the same estimate the decision used. It is exact for counts the store
 * still holds as this policy wrote them. A counter last written with the fixed window's lifetime ends with its own
 * window, so for one window after a bucket moves to the sliding window the wait reported can be longer than needed.
 * A window that holds the epoch's first instant has no window before it, and nothing is read for one.
 */
class SlidingWindowPolicy implements RateLimitPolicyInterface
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

        $previous = $this->previousCount($bucket, $subject, $windowSeconds, $window);
        $current = $this->counters->count($bucket, $subject, $windowSeconds, $window);
        $used = $this->usedAt($previous, $current, $window, $windowSeconds, $now);
        $granted = max(0, min($requested, $limit - $used));
        if ($granted > 0) {
            $this->counters->add(
                $bucket,
                $subject,
                $windowSeconds,
                $window,
                $current,
                $granted,
                ($window + 2) * $windowSeconds - $now
            );
        }
        $remaining = max(0, $limit - $used - $granted);
        $retryAfter = $remaining >= 1
            ? 0
            : $this->retryAfter($previous, $current + $granted, $window, $windowSeconds, $now, $limit);

        return $this->decisions->create($granted, $remaining, $retryAfter);
    }

    /**
     * The count of the window before `$window`; 0 without a read when `$window` is the epoch's first
     *
     * @param string $bucket
     * @param string $subject
     * @param int $windowSeconds
     * @param int $window
     * @return int
     * @throws \Exception whatever the counters throw
     */
    private function previousCount(string $bucket, string $subject, int $windowSeconds, int $window): int
    {
        if ($window === 0) {
            return 0;
        }

        return $this->counters->count($bucket, $subject, $windowSeconds, $window - 1);
    }

    /**
     * The smallest whole number of seconds after which, with no other hit, the estimate is below the limit
     *
     * At `(end - now) + W` seconds the instant is two windows on, where nothing is counted, so the search always ends.
     *
     * @param int $previous
     * @param int $current
     * @param int $window
     * @param int $windowSeconds
     * @param int $now
     * @param int $limit
     * @return int
     */
    private function retryAfter(
        int $previous,
        int $current,
        int $window,
        int $windowSeconds,
        int $now,
        int $limit
    ): int {
        $low = 1;
        $high = ($window + 1) * $windowSeconds - $now + $windowSeconds;
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($this->usedAt($previous, $current, $window, $windowSeconds, $now + $middle) <= $limit - 1) {
                $high = $middle;
                continue;
            }
            $low = $middle + 1;
        }

        return $low;
    }

    /**
     * The estimate at instant `$at`, from the counts known in `$window`
     *
     * Inside `$window` the counts are `$previous` and `$current`; inside the next window `$current` becomes the
     * previous count and nothing is current; from the window after that on, nothing is counted.
     *
     * @param int $previous
     * @param int $current
     * @param int $window
     * @param int $windowSeconds
     * @param int $at
     * @return int
     */
    private function usedAt(int $previous, int $current, int $window, int $windowSeconds, int $at): int
    {
        $atWindow = intdiv($at, $windowSeconds);
        $share = $windowSeconds - ($at - $atWindow * $windowSeconds);
        if ($atWindow === $window) {
            return $this->weighted($previous, $share, $windowSeconds) + $current;
        }
        if ($atWindow === $window + 1) {
            return $this->weighted($current, $share, $windowSeconds);
        }

        return 0;
    }

    /**
     * `floor($count * $share / $windowSeconds)` without forming the product
     *
     * Exact for any count of 0 or more and `0 <= $share <= $windowSeconds <= 2147483647`: the whole windows in the
     * count are weighted apart from the rest, whose product with the share stays below `$windowSeconds` squared.
     *
     * @param int $count
     * @param int $share
     * @param int $windowSeconds
     * @return int
     */
    private function weighted(int $count, int $share, int $windowSeconds): int
    {
        return intdiv($count, $windowSeconds) * $share + intdiv(($count % $windowSeconds) * $share, $windowSeconds);
    }
}
