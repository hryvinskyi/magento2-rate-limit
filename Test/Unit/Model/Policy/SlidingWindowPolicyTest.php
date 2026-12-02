<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Model\Policy;

use Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterface;
use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;
use Hryvinskyi\RateLimit\Model\CacheCounterStore;
use Hryvinskyi\RateLimit\Model\Data\RateLimitRule;
use Hryvinskyi\RateLimit\Model\Policy\FixedWindowPolicy;
use Hryvinskyi\RateLimit\Model\Policy\SlidingWindowPolicy;
use Hryvinskyi\RateLimit\Test\Unit\Fake\CacheFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\DecisionFactoryFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\EncryptorFake;
use PHPUnit\Framework\TestCase;

/**
 * The sliding window counts the previous window's hits, weighted by the share of it still inside the sliding window,
 * on top of this window's, in the counters the fixed window uses
 */
class SlidingWindowPolicyTest extends TestCase
{
    /** The start of a minute */
    private const MINUTE = 1794528000;

    /** The longest window a rule accepts */
    private const LONGEST_WINDOW = 2147483647;

    /** The largest limit a rule accepts, and the largest count a counter stores */
    private const LARGEST_LIMIT = 999999999999999999;

    private const BUCKET = 'guest_form';

    private const SUBJECT = '203.0.113.77';

    /**
     * @var CacheFake
     */
    private CacheFake $cache;

    /**
     * @var CacheCounterStore
     */
    private CacheCounterStore $counters;

    /**
     * @var SlidingWindowPolicy
     */
    private SlidingWindowPolicy $policy;

    protected function setUp(): void
    {
        $this->cache = new CacheFake();
        $this->counters = new CacheCounterStore($this->cache, new EncryptorFake());
        $this->policy = new SlidingWindowPolicy($this->counters, new DecisionFactoryFake());
    }

    public function testHalfOfAFullPreviousWindowStillWeighsHalfwayThroughTheNextOne(): void
    {
        $rule = $this->rule(10, 60);
        self::assertSame(10, $this->policy->take($rule, self::SUBJECT, self::MINUTE - 30, 10)->getGranted());

        $decision = $this->policy->take($rule, self::SUBJECT, self::MINUTE + 30, 6);

        self::assertSame([5, 0], [$decision->getGranted(), $decision->getRemaining()]);
        self::assertSame(
            ['10', '5'],
            array_column($this->cache->entries, 'data'),
            'Each window keeps only what was granted in it, not the estimate.'
        );
    }

    public function testALimitSpentAtTheEndOfAWindowIsStillSpentAtTheStartOfTheNext(): void
    {
        $rule = $this->rule(4, 60);
        self::assertSame(4, $this->policy->take($rule, self::SUBJECT, self::MINUTE + 59, 4)->getGranted());

        self::assertSame(0, $this->policy->take($rule, self::SUBJECT, self::MINUTE + 60, 1)->getGranted());
    }

    public function testARequestForNothingReportsWhatIsLeftAndCountsNothing(): void
    {
        $rule = $this->rule(4, 60);
        $this->policy->take($rule, self::SUBJECT, self::MINUTE + 10, 2);
        $entries = $this->cache->entries;

        $decision = $this->policy->take($rule, self::SUBJECT, self::MINUTE + 20, 0);

        self::assertSame([0, 2, 0], $this->fields($decision));
        self::assertSame($entries, $this->cache->entries, 'No counter changed.');
    }

    public function testAGrantIsKeptUnderTheFixedWindowsKeyUntilTheNextWindowEnds(): void
    {
        $this->policy->take($this->rule(4, 60), self::SUBJECT, self::MINUTE + 45, 1);

        self::assertCount(1, $this->cache->entries);
        $entry = array_values($this->cache->entries)[0];
        self::assertSame('1', $entry['data'], 'The entry holds only the count.');
        self::assertSame(['HRYVINSKYI_RATE_LIMIT'], $entry['tags']);
        self::assertSame(75, $entry['lifetime'], 'The next window still weighs this one, so it lives to its end.');

        $fixedCache = new CacheFake();
        $fixed = new FixedWindowPolicy(
            new CacheCounterStore($fixedCache, new EncryptorFake()),
            new DecisionFactoryFake()
        );
        $fixed->take(
            new RateLimitRule(RateLimitRuleInterface::FIXED_WINDOW, self::BUCKET, 4, 60),
            self::SUBJECT,
            self::MINUTE + 45,
            1
        );
        self::assertSame(array_keys($fixedCache->entries), array_keys($this->cache->entries));
    }

    public function testTheEstimateIsExactWhereThePreviousCountTimesItsShareLeavesTheIntegerRange(): void
    {
        $this->counters->add(
            self::BUCKET,
            self::SUBJECT,
            self::LONGEST_WINDOW,
            0,
            0,
            self::LARGEST_LIMIT,
            self::LONGEST_WINDOW
        );

        // One second into window 1: the previous count weighs (W - 1) / W of itself
        $decision = $this->policy->take(
            $this->rule(self::LARGEST_LIMIT, self::LONGEST_WINDOW),
            self::SUBJECT,
            self::LONGEST_WINDOW + 1,
            0
        );

        self::assertSame(465661288, $decision->getRemaining());
    }

    public function testAWindowLongerThanTheTimeSinceTheEpochHasNoPreviousWindowToRead(): void
    {
        $decision = $this->policy->take($this->rule(4, self::LONGEST_WINDOW), self::SUBJECT, self::MINUTE, 1);

        self::assertSame([1, 3], [$decision->getGranted(), $decision->getRemaining()]);
    }

    /**
     * @param int $limit
     * @param int $windowSeconds
     * @return RateLimitRule
     */
    private function rule(int $limit, int $windowSeconds): RateLimitRule
    {
        return new RateLimitRule(RateLimitRuleInterface::SLIDING_WINDOW, self::BUCKET, $limit, $windowSeconds);
    }

    /**
     * @param RateLimitDecisionInterface $decision
     * @return array{int, int|null, int}
     */
    private function fields(RateLimitDecisionInterface $decision): array
    {
        return [$decision->getGranted(), $decision->getRemaining(), $decision->getRetryAfter()];
    }
}
