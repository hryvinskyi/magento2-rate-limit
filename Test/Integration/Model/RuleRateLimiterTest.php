<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Integration\Model;

use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;
use Hryvinskyi\RateLimit\Api\RateLimitRuleFactoryInterface;
use Hryvinskyi\RateLimit\Api\RuleRateLimiterInterface;
use Hryvinskyi\RateLimit\Test\Integration\Fixture\SettableClock;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The rule limiter and the rule factory the container builds: the sliding window resolves from the policy pool and
 * carries a window's count over into the next one in the platform's real cache, and a rule outside its grammar is
 * refused to the caller as it is
 *
 * Only the clock is the test's own, so that the window can roll over without waiting. Every run counts for subjects
 * of its own, and its counters end with the window after theirs, so nothing is left for another run to find.
 */
class RuleRateLimiterTest extends TestCase
{
    /** The start of a minute */
    private const MINUTE = 1794528000;

    public function testASlidingWindowStillWeighsTheLastWindowAfterItRollsOver(): void
    {
        $clock = new SettableClock(self::MINUTE + 59);
        $limiter = Bootstrap::getObjectManager()->create(RuleRateLimiterInterface::class, ['clock' => $clock]);
        self::assertInstanceOf(RuleRateLimiterInterface::class, $limiter);
        $rule = $this->rules()->create(RateLimitRuleInterface::SLIDING_WINDOW, 'b', 2, 60);
        $subject = 's-' . bin2hex(random_bytes(8));

        self::assertSame(2, $limiter->consume($rule, $subject, 2)->getGranted());

        $clock->now = self::MINUTE + 60;
        $decision = $limiter->consume($rule, $subject, 1);
        self::assertSame([0, 0], [$decision->getGranted(), $decision->getRemaining()]);
        self::assertGreaterThan(0, $decision->getRetryAfter());
        self::assertSame(
            1,
            $limiter->consume($rule, 'another-' . bin2hex(random_bytes(8)), 1)->getGranted(),
            'The refusal is for the subject that spent its limit, not for every subject.'
        );
    }

    public function testARuleWithABucketOutsideItsGrammarIsRefusedToTheCaller(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->rules()->create(RateLimitRuleInterface::FIXED_WINDOW, 'Bad-Bucket', 1, 60);
    }

    /**
     * The rule factory the container builds
     *
     * @return RateLimitRuleFactoryInterface
     */
    private function rules(): RateLimitRuleFactoryInterface
    {
        $rules = Bootstrap::getObjectManager()->get(RateLimitRuleFactoryInterface::class);
        self::assertInstanceOf(RateLimitRuleFactoryInterface::class, $rules);

        return $rules;
    }
}
