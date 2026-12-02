<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Api;

/**
 * Bounds how much of something a subject may do in a fixed window of time, per bucket
 *
 * A window is the stretch of `$windowSeconds` seconds the clock is in, counted from the epoch; a new window starts
 * every subject of every bucket at zero. The subject is never stored, logged or shown. When the counters cannot be
 * read or written, everything asked for is granted: a limiter that fails closed would turn a cache outage into an
 * outage of whatever it guards.
 *
 * @api
 */
interface RateLimiterInterface
{
    /**
     * Grant as many of `$requested` as the subject has left in the current window, and count what was granted
     *
     * A limit of 0 means no limit: everything asked for is granted and nothing is counted. A limit above
     * 999999999999999999 is no limit too, since no count can reach it. A window above 2147483647 seconds is counted as
     * a window of 2147483647 seconds.
     *
     * @param string $bucket what is counted: a lower-case letter, then up to 31 lower-case letters, digits or
     *     underscores
     * @param string $subject whom it is counted for
     * @param int $requested 0 or more
     * @param int $limit 0 or more
     * @param int $windowSeconds 1 or more
     * @return int how many were granted, from 0 to `$requested`
     * @throws \InvalidArgumentException for a bucket outside its grammar, a negative request or limit, or an empty
     *     window
     * @phpstan-impure
     */
    public function take(string $bucket, string $subject, int $requested, int $limit, int $windowSeconds): int;

    /**
     * Count one hit of the subject; whether it was within the limit
     *
     * The same as asking `take()` for one and being granted it.
     *
     * @param string $bucket what is counted, in the grammar of `take()`
     * @param string $subject whom it is counted for
     * @param int $limit 0 or more; 0 means no limit
     * @param int $windowSeconds 1 or more
     * @return bool
     * @throws \InvalidArgumentException for arguments `take()` refuses
     * @phpstan-impure
     */
    public function hit(string $bucket, string $subject, int $limit, int $windowSeconds): bool;
}
