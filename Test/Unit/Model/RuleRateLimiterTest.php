<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Model;

use Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterface;
use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;
use Hryvinskyi\RateLimit\Model\CacheCounterStore;
use Hryvinskyi\RateLimit\Model\Data\RateLimitRule;
use Hryvinskyi\RateLimit\Model\Policy\FixedWindowPolicy;
use Hryvinskyi\RateLimit\Model\Policy\SlidingWindowPolicy;
use Hryvinskyi\RateLimit\Model\RuleRateLimiter;
use Hryvinskyi\RateLimit\Test\Unit\Fake\CacheFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\ClockFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\DecisionFactoryFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\EncryptorFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\LoggerFake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The decision the rule limiter reaches: a rule with no limit and a counter that fails both answer "not counted", a
 * request for nothing is a peek the policy answers, a policy code no policy answers is refused before the cache is
 * asked, and a pool that does not map codes to policies is refused when the limiter is built
 */
class RuleRateLimiterTest extends TestCase
{
    /** The start of a minute */
    private const MINUTE = 1794528000;

    private const SUBJECT = '203.0.113.77';

    /**
     * @var CacheFake
     */
    private CacheFake $cache;

    /**
     * @var RuleRateLimiter
     */
    private RuleRateLimiter $limiter;

    protected function setUp(): void
    {
        $this->cache = new CacheFake();
        $this->limiter = new RuleRateLimiter(
            $this->policies(),
            new ClockFake(self::MINUTE + 10),
            new DecisionFactoryFake(),
            new LoggerFake()
        );
    }

    public function testARuleWithNoLimitGrantsEverythingAndCountsNothing(): void
    {
        $decision = $this->limiter->consume($this->rule(RateLimitRuleInterface::FIXED_WINDOW, 0), self::SUBJECT, 5);

        self::assertSame([5, null, 0], $this->fields($decision));
    }

    public function testACacheThatFailsGrantsEverythingAndCountsNothing(): void
    {
        $this->cache->failure = new \RuntimeException('The cache backend is gone.');

        $decision = $this->limiter->consume($this->rule(RateLimitRuleInterface::FIXED_WINDOW, 4), self::SUBJECT, 5);

        self::assertSame([5, null, 0], $this->fields($decision));
    }

    public function testAPolicyCodeNoPolicyAnswersIsRefusedBeforeTheCacheIsAsked(): void
    {
        try {
            $this->limiter->consume($this->rule('token_bucket', 4), self::SUBJECT, 1);
            self::fail('A rule whose policy no policy answers was consumed.');
        } catch (\InvalidArgumentException) {
            self::assertSame(0, $this->cache->loads + $this->cache->saves);
        }
    }

    public function testARequestForNothingReportsWhatIsLeftAndCountsNothing(): void
    {
        $rule = $this->rule(RateLimitRuleInterface::FIXED_WINDOW, 4);
        $this->limiter->consume($rule, self::SUBJECT, 2);
        $entries = $this->cache->entries;

        $decision = $this->limiter->consume($rule, self::SUBJECT, 0);

        self::assertSame([0, 2, 0], $this->fields($decision));
        self::assertSame($entries, $this->cache->entries, 'No counter changed.');
    }

    public function testARequestForNothingUnderNoLimitIsNotCounted(): void
    {
        $decision = $this->limiter->consume($this->rule(RateLimitRuleInterface::FIXED_WINDOW, 0), self::SUBJECT, 0);

        self::assertSame([0, null, 0], $this->fields($decision));
    }

    /**
     * @return array<string, array{array<mixed>}>
     */
    public static function misconfiguredPools(): array
    {
        return [
            'an item that is not a policy' => [['fixed_window' => new \stdClass()]],
            'a key that is not a string' => [[0 => new FixedWindowPolicy(
                new CacheCounterStore(new CacheFake(), new EncryptorFake()),
                new DecisionFactoryFake()
            )]],
            'a key outside the policy code grammar' => [['token-bucket' => new FixedWindowPolicy(
                new CacheCounterStore(new CacheFake(), new EncryptorFake()),
                new DecisionFactoryFake()
            )]],
        ];
    }

    /**
     * @param array<mixed> $policies
     */
    #[DataProvider('misconfiguredPools')]
    public function testAPoolThatDoesNotMapCodesToPoliciesIsRefusedWhenTheLimiterIsBuilt(array $policies): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RuleRateLimiter($policies, new ClockFake(self::MINUTE), new DecisionFactoryFake(), new LoggerFake());
    }

    /**
     * Both policies, over the cache of the test
     *
     * @return array<string, FixedWindowPolicy|SlidingWindowPolicy>
     */
    private function policies(): array
    {
        $counters = new CacheCounterStore($this->cache, new EncryptorFake());

        return [
            RateLimitRuleInterface::FIXED_WINDOW => new FixedWindowPolicy($counters, new DecisionFactoryFake()),
            RateLimitRuleInterface::SLIDING_WINDOW => new SlidingWindowPolicy($counters, new DecisionFactoryFake()),
        ];
    }

    /**
     * @param string $policy
     * @param int $limit
     * @return RateLimitRule
     */
    private function rule(string $policy, int $limit): RateLimitRule
    {
        return new RateLimitRule($policy, 'guest_form', $limit, 60);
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
