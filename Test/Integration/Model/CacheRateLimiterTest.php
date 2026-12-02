<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Integration\Model;

use Hryvinskyi\RateLimit\Api\RateLimiterInterface;
use Hryvinskyi\RateLimit\Api\RuleRateLimiterInterface;
use Hryvinskyi\RateLimit\Test\Integration\Fixture\CacheTypesOff;
use Hryvinskyi\RateLimit\Test\Integration\Fixture\SettableClock;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The limiter the container builds counts in the platform's real cache: a subject's hits are remembered between
 * calls, two subjects never share a count, a new window starts clean, and cleaning or switching off the cache types
 * leaves the counts in place
 *
 * Only the clock is the test's own, so that the window can roll over without waiting. Every run counts for subjects
 * of its own, and its counters end with their window, so nothing is left for another run to find.
 */
class CacheRateLimiterTest extends TestCase
{
    /** The start of a minute */
    private const MINUTE = 1794528000;

    /**
     * @var CacheTypesOff|null
     */
    private ?CacheTypesOff $cacheTypesOff = null;

    protected function tearDown(): void
    {
        $this->cacheTypesOff?->restore();
        $this->cacheTypesOff = null;
    }

    public function testCleaningAndSwitchingOffEveryCacheTypeLeavesALimitInForce(): void
    {
        $limiter = $this->limiter(new SettableClock(self::MINUTE + 10));
        self::assertInstanceOf(RateLimiterInterface::class, $limiter);
        $cacheTypesOff = Bootstrap::getObjectManager()->create(CacheTypesOff::class);
        self::assertInstanceOf(CacheTypesOff::class, $cacheTypesOff);
        $this->cacheTypesOff = $cacheTypesOff;
        $subject = 's-' . bin2hex(random_bytes(8));

        self::assertTrue($limiter->hit('b', $subject, 2, 60));
        self::assertTrue($limiter->hit('b', $subject, 2, 60));

        self::assertContains('config', $cacheTypesOff->cleanAndSwitchOff());
        self::assertFalse(
            $limiter->hit('b', $subject, 2, 60),
            'The count outlives a clean of every cache type and is read with every type off.'
        );
        self::assertTrue(
            $limiter->hit('b', 'another-' . bin2hex(random_bytes(8)), 2, 60),
            'The refusal is for the subject over its limit, not for every subject.'
        );
    }

    public function testASubjectOverItsLimitIsRefusedUntilTheWindowRollsOver(): void
    {
        $clock = new SettableClock(self::MINUTE + 10);
        $limiter = $this->limiter($clock);
        self::assertInstanceOf(RateLimiterInterface::class, $limiter);
        $subject = 's-' . bin2hex(random_bytes(8));
        $another = 'another-' . bin2hex(random_bytes(8));

        $hits = [];
        for ($hit = 0; $hit < 4; ++$hit) {
            $hits[] = $limiter->hit('b', $subject, 3, 60);
        }

        self::assertSame([true, true, true, false], $hits);
        self::assertTrue($limiter->hit('b', $another, 3, 60), 'Another subject has a count of its own.');

        $clock->now = self::MINUTE + 60;
        self::assertTrue($limiter->hit('b', $subject, 3, 60), 'The next window starts clean.');
    }

    /**
     * The limiter the container builds, over a rule limiter the container builds with the test's clock
     *
     * @param SettableClock $clock
     * @return mixed
     */
    private function limiter(SettableClock $clock): mixed
    {
        $ruleLimiter = Bootstrap::getObjectManager()->create(RuleRateLimiterInterface::class, ['clock' => $clock]);

        return Bootstrap::getObjectManager()->create(RateLimiterInterface::class, ['limiter' => $ruleLimiter]);
    }
}
