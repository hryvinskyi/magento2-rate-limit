<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Fake;

use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;
use Hryvinskyi\RateLimit\Api\RateLimitRuleFactoryInterface;
use Hryvinskyi\RateLimit\Model\Data\RateLimitRule;

/**
 * Builds the real rule, its refusals included, without the generated factory
 */
class RuleFactoryFake implements RateLimitRuleFactoryInterface
{
    /**
     * @inheritDoc
     */
    public function create(string $policy, string $bucket, int $limit, int $windowSeconds): RateLimitRuleInterface
    {
        return new RateLimitRule($policy, $bucket, $limit, $windowSeconds);
    }
}
