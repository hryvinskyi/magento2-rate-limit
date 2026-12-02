<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Model\Data;

use Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterface;
use Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterfaceFactory;
use Hryvinskyi\RateLimit\Api\RateLimitDecisionFactoryInterface;

/**
 * The typed decision factory, over the factory the platform generates for the decision's contract
 */
class RateLimitDecisionFactoryAdapter implements RateLimitDecisionFactoryInterface
{
    /**
     * @param RateLimitDecisionInterfaceFactory $generated
     */
    public function __construct(private readonly RateLimitDecisionInterfaceFactory $generated)
    {
    }

    /**
     * @inheritDoc
     */
    public function create(int $granted, ?int $remaining, int $retryAfter): RateLimitDecisionInterface
    {
        return $this->generated->create([
            'granted' => $granted,
            'remaining' => $remaining,
            'retryAfter' => $retryAfter,
        ]);
    }
}
