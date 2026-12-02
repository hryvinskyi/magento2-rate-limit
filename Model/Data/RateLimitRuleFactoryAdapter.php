<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Model\Data;

use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;
use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterfaceFactory;
use Hryvinskyi\RateLimit\Api\RateLimitRuleFactoryInterface;

/**
 * The typed rule factory, over the factory the platform generates for the rule's contract
 */
class RateLimitRuleFactoryAdapter implements RateLimitRuleFactoryInterface
{
    /**
     * @param RateLimitRuleInterfaceFactory $generated
     */
    public function __construct(private readonly RateLimitRuleInterfaceFactory $generated)
    {
    }

    /**
     * @inheritDoc
     */
    public function create(string $policy, string $bucket, int $limit, int $windowSeconds): RateLimitRuleInterface
    {
        return $this->generated->create([
            'policy' => $policy,
            'bucket' => $bucket,
            'limit' => $limit,
            'windowSeconds' => $windowSeconds,
        ]);
    }
}
