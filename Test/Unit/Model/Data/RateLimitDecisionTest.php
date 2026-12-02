<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Model\Data;

use Hryvinskyi\RateLimit\Model\Data\RateLimitDecision;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A decision counts nothing below zero, and asks the caller to wait only when nothing is left
 */
class RateLimitDecisionTest extends TestCase
{
    /**
     * @return array<string, array{int, int|null, int}>
     */
    public static function refusedDecisions(): array
    {
        return [
            'a negative grant' => [-1, 0, 0],
            'a negative remainder' => [0, -1, 0],
            'a negative wait' => [0, 0, -1],
            'a wait while one is still left' => [0, 1, 5],
            'a wait when nothing was counted' => [0, null, 5],
        ];
    }

    #[DataProvider('refusedDecisions')]
    public function testADecisionOutsideItsInvariantsIsRefused(int $granted, ?int $remaining, int $retryAfter): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RateLimitDecision($granted, $remaining, $retryAfter);
    }

    public function testAWaitIsAcceptedWhenNothingIsLeft(): void
    {
        $decision = new RateLimitDecision(0, 0, 5);

        self::assertSame([0, 5], [$decision->getRemaining(), $decision->getRetryAfter()]);
    }
}
