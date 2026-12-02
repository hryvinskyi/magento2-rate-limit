<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Model\Data;

use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;

/**
 * A rate limit rule that cannot be built outside its grammar and ranges
 *
 * The policy code and the bucket share one grammar. The limit stops at the largest count a counter stores (18
 * digits), so no sum the policies form can leave the integer range. The window stops at 2147483647 seconds, so the
 * sliding estimate stays exact in integer arithmetic.
 */
class RateLimitRule implements RateLimitRuleInterface
{
    /**
     * @param string $policy
     * @param string $bucket
     * @param int $limit
     * @param int $windowSeconds
     * @throws \InvalidArgumentException for a value outside the rule's grammar or ranges
     */
    public function __construct(
        private readonly string $policy,
        private readonly string $bucket,
        private readonly int $limit,
        private readonly int $windowSeconds
    ) {
        if (preg_match(self::CODE_PATTERN, $policy) !== 1) {
            throw new \InvalidArgumentException('A rate limit policy is a lower-case code of up to 32 characters.');
        }
        if (preg_match(self::CODE_PATTERN, $bucket) !== 1) {
            throw new \InvalidArgumentException('A rate limit bucket is a lower-case code of up to 32 characters.');
        }
        if ($limit < 0
            || $limit > self::MAX_LIMIT
            || $windowSeconds < 1
            || $windowSeconds > self::MAX_WINDOW_SECONDS
        ) {
            throw new \InvalidArgumentException(
                'A rate limit is from 0 to 999999999999999999, its window from one second to 2147483647 seconds.'
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getPolicy(): string
    {
        return $this->policy;
    }

    /**
     * @inheritDoc
     */
    public function getBucket(): string
    {
        return $this->bucket;
    }

    /**
     * @inheritDoc
     */
    public function getLimit(): int
    {
        return $this->limit;
    }

    /**
     * @inheritDoc
     */
    public function getWindowSeconds(): int
    {
        return $this->windowSeconds;
    }
}
