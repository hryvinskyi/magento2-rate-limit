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
use Hryvinskyi\RateLimit\Test\Unit\Fake\CacheFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\DecisionFactoryFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\EncryptorFake;
use PHPUnit\Framework\TestCase;

/**
 * The fixed window counts only this window's hits, and a subject that has used them up waits for the window to end
 */
class FixedWindowPolicyTest extends TestCase
{
    /** The start of a minute */
    private const MINUTE = 1794528000;

    private const SUBJECT = '203.0.113.77';

    /**
     * @var FixedWindowPolicy
     */
    private FixedWindowPolicy $policy;

    /**
     * @var RateLimitRule
     */
    private RateLimitRule $rule;

    protected function setUp(): void
    {
        $this->policy = new FixedWindowPolicy(
            new CacheCounterStore(new CacheFake(), new EncryptorFake()),
            new DecisionFactoryFake()
        );
        $this->rule = new RateLimitRule(RateLimitRuleInterface::FIXED_WINDOW, 'guest_form', 4, 60);
    }

    public function testAGrantThatLeavesSomeAsksForNoWait(): void
    {
        $decision = $this->policy->take($this->rule, self::SUBJECT, self::MINUTE + 10, 3);

        self::assertSame([3, 1, 0], $this->fields($decision));
    }

    public function testASubjectThatUsedUpTheLimitWaitsForTheEndOfTheWindow(): void
    {
        $decision = $this->policy->take($this->rule, self::SUBJECT, self::MINUTE + 45, 4);

        self::assertSame([4, 0, 15], $this->fields($decision));
    }

    public function testTheNextWindowStartsWithNothingUsed(): void
    {
        self::assertSame(4, $this->policy->take($this->rule, self::SUBJECT, self::MINUTE + 59, 4)->getGranted());

        self::assertSame(1, $this->policy->take($this->rule, self::SUBJECT, self::MINUTE + 60, 1)->getGranted());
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
