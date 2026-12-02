<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Model\Data;

use Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterface;

/**
 * A rate limit decision that cannot be built outside its invariants
 *
 * Nothing is negative, and a wait is asked for only when nothing is left: a decision that counted nothing (no
 * `remaining`) asks for no wait either.
 */
class RateLimitDecision implements RateLimitDecisionInterface
{
    /**
     * Every parameter stays required. In production mode the generated factory treats a null argument as missing
     * and falls back to the parameter's default; `remaining` reaches the decision as null only because it has none.
     *
     * @param int $granted
     * @param int|null $remaining
     * @param int $retryAfter
     * @throws \InvalidArgumentException for a decision outside its invariants
     */
    public function __construct(
        private readonly int $granted,
        private readonly ?int $remaining,
        private readonly int $retryAfter
    ) {
        if ($granted < 0 || ($remaining !== null && $remaining < 0) || $retryAfter < 0) {
            throw new \InvalidArgumentException('A rate limit decision holds no negative number.');
        }
        if ($retryAfter > 0 && $remaining !== 0) {
            throw new \InvalidArgumentException('A rate limit decision asks for a wait only when nothing is left.');
        }
    }

    /**
     * @inheritDoc
     */
    public function getGranted(): int
    {
        return $this->granted;
    }

    /**
     * @inheritDoc
     */
    public function getRemaining(): ?int
    {
        return $this->remaining;
    }

    /**
     * @inheritDoc
     */
    public function getRetryAfter(): int
    {
        return $this->retryAfter;
    }
}
