<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Api;

use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;

/**
 * Creates a rate limit rule from its parts
 *
 * @api
 */
interface RateLimitRuleFactoryInterface
{
    /**
     * A rule counted by the policy `$policy` in `$bucket`, of `$limit` per `$windowSeconds`
     *
     * @param string $policy a policy code: a lower-case letter, then up to 31 lower-case letters, digits or underscores
     * @param string $bucket what is counted, in the grammar of the policy code
     * @param int $limit from 0 to 999999999999999999; 0 means no limit
     * @param int $windowSeconds from 1 to 2147483647
     * @return RateLimitRuleInterface
     * @throws \InvalidArgumentException for a value outside the rule's grammar or ranges
     */
    public function create(string $policy, string $bucket, int $limit, int $windowSeconds): RateLimitRuleInterface;
}
