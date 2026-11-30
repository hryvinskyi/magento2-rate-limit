<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Integration\Fixture;

use Hryvinskyi\Clock\Api\UtcClockInterface;

/**
 * A clock the test moves, so that a window can end without the test waiting for it
 */
class SettableClock implements UtcClockInterface
{
    /**
     * @param int $now The time it tells, in Unix seconds
     */
    public function __construct(public int $now)
    {
    }

    /**
     * @inheritDoc
     */
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@' . $this->now);
    }
}
