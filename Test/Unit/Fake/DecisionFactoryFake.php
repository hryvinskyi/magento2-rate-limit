<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Fake;

use Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterface;
use Hryvinskyi\RateLimit\Api\RateLimitDecisionFactoryInterface;
use Hryvinskyi\RateLimit\Model\Data\RateLimitDecision;

/**
 * Builds the real decision, invariants included, without the generated factory
 */
class DecisionFactoryFake implements RateLimitDecisionFactoryInterface
{
    /**
     * @inheritDoc
     */
    public function create(int $granted, ?int $remaining, int $retryAfter): RateLimitDecisionInterface
    {
        return new RateLimitDecision($granted, $remaining, $retryAfter);
    }
}
