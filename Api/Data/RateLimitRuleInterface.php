<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Api\Data;

/**
 * What is limited: the policy that counts it, the bucket it is counted in, the limit and the length of its window
 *
 * A rule is valid by construction. Its policy code and its bucket each match `CODE_PATTERN`: a lower-case letter
 * followed by up to 31 lower-case letters, digits or underscores. Its limit is from 0 to `MAX_LIMIT`, and a limit of 0
 * is no limit; its window is from 1 to `MAX_WINDOW_SECONDS` seconds. Windows are counted from the epoch: window number
 * `intdiv($now, $windowSeconds)` holds the instant `$now`.
 *
 * @api
 */
interface RateLimitRuleInterface
{
    public const FIXED_WINDOW = 'fixed_window';
    public const SLIDING_WINDOW = 'sliding_window';

    /**
     * The grammar of a policy code and of a bucket
     */
    public const CODE_PATTERN = '/^[a-z][a-z0-9_]{0,31}\z/';

    /**
     * The largest limit, which is the largest count a counter stores
     */
    public const MAX_LIMIT = 999999999999999999;

    /**
     * The longest window, the longest the sliding estimate stays exact for in integer arithmetic
     */
    public const MAX_WINDOW_SECONDS = 2147483647;

    /**
     * The code of the policy that counts the rule
     *
     * @return string
     */
    public function getPolicy(): string;

    /**
     * What is counted
     *
     * @return string
     */
    public function getBucket(): string;

    /**
     * How many a subject may be granted; 0 means no limit
     *
     * @return int
     */
    public function getLimit(): int;

    /**
     * The length of a window, from 1 to `MAX_WINDOW_SECONDS` seconds
     *
     * @return int
     */
    public function getWindowSeconds(): int;
}
