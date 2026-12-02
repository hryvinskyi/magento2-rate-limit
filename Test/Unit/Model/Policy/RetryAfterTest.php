<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Model\Policy;

use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;
use Hryvinskyi\RateLimit\Api\RateLimitPolicyInterface;
use Hryvinskyi\RateLimit\Model\CacheCounterStore;
use Hryvinskyi\RateLimit\Model\Data\RateLimitRule;
use Hryvinskyi\RateLimit\Model\Policy\FixedWindowPolicy;
use Hryvinskyi\RateLimit\Model\Policy\SlidingWindowPolicy;
use Hryvinskyi\RateLimit\Test\Unit\Fake\CacheFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\DecisionFactoryFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\EncryptorFake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A decision that leaves nothing names the exact wait: with no other hit, one more is granted after that many seconds
 * and refused a second earlier
 */
class RetryAfterTest extends TestCase
{
    /** The start of a minute */
    private const MINUTE = 1794528000;

    /** A limit no history reaches, so every grant of the history is whole */
    private const UNREACHED = 999999999999999999;

    private const BUCKET = 'guest_form';

    private const SUBJECT = '203.0.113.77';

    /**
     * Policy, limit, window seconds, the grants before (instant, amount), the instant of the decision, the request
     *
     * @return array<string, array{string, int, int, list<array{int, int}>, int, int}>
     */
    public static function decisionsThatLeaveNothing(): array
    {
        $fixed = RateLimitRuleInterface::FIXED_WINDOW;
        $sliding = RateLimitRuleInterface::SLIDING_WINDOW;

        return [
            'fixed, a refusal in the middle of a window' => [
                $fixed,
                4,
                60,
                [[self::MINUTE + 10, 4]],
                self::MINUTE + 30,
                1,
            ],
            'fixed, the limit used up at the last second of a window' => [$fixed, 4, 60, [], self::MINUTE + 59, 4],
            'sliding, the weighted previous window fills what this one leaves' => [
                $sliding,
                4,
                60,
                [[self::MINUTE - 30, 4], [self::MINUTE + 5, 1]],
                self::MINUTE + 10,
                1,
            ],
            'sliding, this window holds the limit and the previous one nothing' => [
                $sliding,
                4,
                60,
                [[self::MINUTE + 10, 4]],
                self::MINUTE + 10,
                1,
            ],
            'sliding, this window holds more than the limit' => [
                $sliding,
                2,
                60,
                [[self::MINUTE + 10, 5]],
                self::MINUTE + 20,
                1,
            ],
            'sliding, a refusal at the first second of a window' => [
                $sliding,
                4,
                60,
                [[self::MINUTE - 1, 4]],
                self::MINUTE,
                1,
            ],
            'sliding, a window of one second' => [$sliding, 1, 1, [], self::MINUTE, 1],
            'sliding, a partial grant that uses up the rest' => [
                $sliding,
                4,
                60,
                [[self::MINUTE + 5, 2]],
                self::MINUTE + 20,
                3,
            ],
        ];
    }

    /**
     * @param string $policyCode
     * @param int $limit
     * @param int $windowSeconds
     * @param list<array{int, int}> $history
     * @param int $now
     * @param int $requested
     */
    #[DataProvider('decisionsThatLeaveNothing')]
    public function testOneMoreIsGrantedAfterTheWaitAndRefusedASecondBefore(
        string $policyCode,
        int $limit,
        int $windowSeconds,
        array $history,
        int $now,
        int $requested
    ): void {
        $cache = new CacheFake();
        $policy = $this->policy($policyCode, $cache);
        $unreached = new RateLimitRule($policyCode, self::BUCKET, self::UNREACHED, $windowSeconds);
        foreach ($history as [$at, $amount]) {
            self::assertSame($amount, $policy->take($unreached, self::SUBJECT, $at, $amount)->getGranted());
        }
        $rule = new RateLimitRule($policyCode, self::BUCKET, $limit, $windowSeconds);

        $decision = $policy->take($rule, self::SUBJECT, $now, $requested);

        self::assertSame(0, $decision->getRemaining());
        $retryAfter = $decision->getRetryAfter();
        self::assertSame(0, $this->oneMore($policyCode, $cache, $rule, $now + $retryAfter - 1), 'A second too early.');
        self::assertSame(1, $this->oneMore($policyCode, $cache, $rule, $now + $retryAfter), 'After the wait.');
    }

    /**
     * What a request for one is granted at `$at`, on a copy of the counters, so each probe sees the same history
     *
     * @param string $policyCode
     * @param CacheFake $cache
     * @param RateLimitRule $rule
     * @param int $at
     * @return int
     */
    private function oneMore(string $policyCode, CacheFake $cache, RateLimitRule $rule, int $at): int
    {
        $copy = new CacheFake();
        $copy->entries = $cache->entries;

        return $this->policy($policyCode, $copy)->take($rule, self::SUBJECT, $at, 1)->getGranted();
    }

    /**
     * @param string $policyCode
     * @param CacheFake $cache
     * @return RateLimitPolicyInterface
     */
    private function policy(string $policyCode, CacheFake $cache): RateLimitPolicyInterface
    {
        $counters = new CacheCounterStore($cache, new EncryptorFake());
        $decisions = new DecisionFactoryFake();

        return $policyCode === RateLimitRuleInterface::FIXED_WINDOW
            ? new FixedWindowPolicy($counters, $decisions)
            : new SlidingWindowPolicy($counters, $decisions);
    }
}
