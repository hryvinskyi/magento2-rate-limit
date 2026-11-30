<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Fake;

use Hryvinskyi\Clock\Api\UtcClockInterface;

/**
 * A clock the test sets, and makes fail when it is given a failure to throw
 */
class ClockFake implements UtcClockInterface
{
    /**
     * @var \Exception|null
     */
    public ?\Exception $failure = null;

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
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return new \DateTimeImmutable('@' . $this->now);
    }
}
