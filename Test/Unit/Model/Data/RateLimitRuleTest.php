<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Model\Data;

use Hryvinskyi\RateLimit\Model\Data\RateLimitRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A rule cannot exist outside its grammar and ranges: its policy is a code like a bucket, its limit fits the count a
 * counter stores, and its window fits the integer arithmetic of the policies
 */
class RateLimitRuleTest extends TestCase
{
    /**
     * @return array<string, array{string, int, int}>
     */
    public static function refusedRules(): array
    {
        return [
            'a policy code with a character outside its set' => ['token-bucket', 4, 60],
            'a limit one above the largest count a counter stores' => ['fixed_window', 1000000000000000000, 60],
            'a window one second longer than the largest one' => ['fixed_window', 4, 2147483648],
        ];
    }

    #[DataProvider('refusedRules')]
    public function testARuleOutsideItsGrammarOrRangesIsRefused(string $policy, int $limit, int $windowSeconds): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RateLimitRule($policy, 'guest_form', $limit, $windowSeconds);
    }

    public function testTheLongestPolicyCodeTheLargestLimitAndTheLongestWindowAreAccepted(): void
    {
        $policy = 'a' . str_repeat('b', 31);

        $rule = new RateLimitRule($policy, 'guest_form', 999999999999999999, 2147483647);

        self::assertSame(
            [$policy, 999999999999999999, 2147483647],
            [$rule->getPolicy(), $rule->getLimit(), $rule->getWindowSeconds()]
        );
    }
}
