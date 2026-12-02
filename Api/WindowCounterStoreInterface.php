<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Api;

/**
 * Where the counts live: the hits granted to one subject in one bucket, per window
 *
 * The store never keeps or logs the subject itself. A store may fail by throwing any `\Exception`. Callers pass a
 * bucket already in the rule's grammar and a window number of 0 or more.
 *
 * @api
 */
interface WindowCounterStoreInterface
{
    /**
     * The count granted to the subject in the bucket in window number `$window` of `$windowSeconds`
     *
     * 0 when none is kept.
     *
     * @param string $bucket
     * @param string $subject
     * @param int $windowSeconds
     * @param int $window
     * @return int
     * @throws \Exception when the counts cannot be read
     * @phpstan-impure
     */
    public function count(string $bucket, string $subject, int $windowSeconds, int $window): int;

    /**
     * Add `$amount` to that count, keep it for `$lifetimeSeconds`, and return the count it kept
     *
     * The caller passes the count it read for this counter before deciding, so the counter is not read again to add.
     * A store that cannot add atomically saves `$counted + $amount`; a store that can adds `$amount` to what it holds
     * and may ignore `$counted`. Either way it returns the count it kept.
     *
     * `$lifetimeSeconds` is the lifetime the caller asks for; a store may keep the count for less (a cache that caps
     * lifetimes or evicts entries), and a count it drops reads as 0 afterwards.
     *
     * @param string $bucket
     * @param string $subject
     * @param int $windowSeconds
     * @param int $window
     * @param int $counted the count the caller read for this counter before deciding
     * @param int $amount
     * @param int $lifetimeSeconds
     * @return int
     * @throws \Exception when the count cannot be written
     * @phpstan-impure
     */
    public function add(
        string $bucket,
        string $subject,
        int $windowSeconds,
        int $window,
        int $counted,
        int $amount,
        int $lifetimeSeconds
    ): int;
}
