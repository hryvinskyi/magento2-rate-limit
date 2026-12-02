<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Model;

use Hryvinskyi\Clock\Api\UtcClockInterface;
use Hryvinskyi\RateLimit\Api\Data\RateLimitDecisionInterface;
use Hryvinskyi\RateLimit\Api\Data\RateLimitRuleInterface;
use Hryvinskyi\RateLimit\Api\RateLimitDecisionFactoryInterface;
use Hryvinskyi\RateLimit\Api\RateLimitPolicyInterface;
use Hryvinskyi\RateLimit\Api\RuleRateLimiterInterface;
use Psr\Log\LoggerInterface;

/**
 * Decides a request by the policy its rule names, from a pool of policies keyed by their codes
 *
 * Every key of the pool is a policy code in the rule's grammar, or the limiter is not built: a policy under any other
 * key could never be reached by a rule.
 *
 * The request is checked and the policy found before anything is read, so a negative request or a policy code no
 * policy answers is refused without asking the clock or the counters. A rule with a limit of 0 is not counted at all.
 * A request of 0 goes to the policy like any other, which reports what a request would face and counts nothing.
 *
 * The window comes from the UTC instant alone, not from a store's clock, which would resolve a store on every call.
 *
 * When the clock or the counters fail, everything asked for is granted and the decision says nothing was counted: a
 * limiter that failed closed would turn a cache outage into an outage of whatever it guards. One warning for each
 * bucket in the process names the bucket, never the subject. Any `\Exception` the policy throws is taken for such a
 * failure, a fault of the policy's own included, and is logged and let through the same way.
 */
class RuleRateLimiter implements RuleRateLimiterInterface
{
    /**
     * @var array<string, RateLimitPolicyInterface> the policies by code
     */
    private readonly array $policies;

    /**
     * @var array<string, true> the buckets whose failure was logged
     */
    private array $failuresLogged = [];

    /**
     * @param array<mixed> $policies the policies by code
     * @param UtcClockInterface $clock
     * @param RateLimitDecisionFactoryInterface $decisions
     * @param LoggerInterface $logger
     * @throws \InvalidArgumentException for a pool that does not map policy codes to policies
     */
    public function __construct(
        array $policies,
        private readonly UtcClockInterface $clock,
        private readonly RateLimitDecisionFactoryInterface $decisions,
        private readonly LoggerInterface $logger
    ) {
        $pool = [];
        foreach ($policies as $code => $policy) {
            if (!is_string($code)
                || preg_match(RateLimitRuleInterface::CODE_PATTERN, $code) !== 1
                || !$policy instanceof RateLimitPolicyInterface
            ) {
                throw new \InvalidArgumentException('A rate limit policy pool maps policy codes to policies.');
            }
            $pool[$code] = $policy;
        }
        $this->policies = $pool;
    }

    /**
     * @inheritDoc
     */
    public function consume(
        RateLimitRuleInterface $rule,
        string $subject,
        int $requested = 1
    ): RateLimitDecisionInterface {
        if ($requested < 0) {
            throw new \InvalidArgumentException('A rate limit request is 0 or more.');
        }
        $policy = $this->policies[$rule->getPolicy()] ?? null;
        if ($policy === null) {
            throw new \InvalidArgumentException('No rate limit policy answers the code of the rule.');
        }
        if ($rule->getLimit() === 0) {
            return $this->decisions->create($requested, null, 0);
        }

        try {
            $now = $this->clock->now()->getTimestamp();

            return $policy->take($rule, $subject, $now, $requested);
        } catch (\Exception $exception) {
            $this->logFailure($rule->getBucket(), $exception);

            return $this->decisions->create($requested, null, 0);
        }
    }

    /**
     * Warn once for each bucket in the process that its counters could not be used
     *
     * Only the bucket and the kind of failure are logged: the exception's message and trace may carry the cache key,
     * which is derived from the subject.
     *
     * @param string $bucket
     * @param \Exception $exception
     * @return void
     */
    private function logFailure(string $bucket, \Exception $exception): void
    {
        if (isset($this->failuresLogged[$bucket])) {
            return;
        }
        $this->failuresLogged[$bucket] = true;
        $this->logger->warning(
            'A rate limit could not be checked, so the request was let through.',
            ['bucket' => $bucket, 'failure' => $exception::class]
        );
    }
}
