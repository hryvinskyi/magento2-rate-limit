<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Model;

use Hryvinskyi\RateLimit\Model\CacheCounterStore;
use Hryvinskyi\RateLimit\Model\CacheRateLimiter;
use Hryvinskyi\RateLimit\Model\Policy\FixedWindowPolicy;
use Hryvinskyi\RateLimit\Model\Policy\SlidingWindowPolicy;
use Hryvinskyi\RateLimit\Model\RuleRateLimiter;
use Hryvinskyi\RateLimit\Test\Unit\Fake\CacheFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\ClockFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\DecisionFactoryFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\EncryptorFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\LoggerFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\RuleFactoryFake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * Allowances in fixed windows: a request takes only what is left, a limit of 0 is no limit, a failing cache or clock
 * lets everything through and says so once for each bucket, the cache never holds the subject, a counter ends with
 * its window, and arguments outside the contract are refused
 */
class CacheRateLimiterTest extends TestCase
{
    /** The start of a minute */
    private const MINUTE = 1794528000;

    /** A full address, as a per-client limit would see one */
    private const SUBJECT = '203.0.113.77';

    /**
     * @var CacheFake
     */
    private CacheFake $cache;

    /**
     * @var ClockFake
     */
    private ClockFake $clock;

    /**
     * @var LoggerFake
     */
    private LoggerFake $logger;

    /**
     * @var CacheRateLimiter
     */
    private CacheRateLimiter $limiter;

    protected function setUp(): void
    {
        $this->cache = new CacheFake();
        $this->clock = new ClockFake(self::MINUTE + 10);
        $this->logger = new LoggerFake();
        $counters = new CacheCounterStore($this->cache, new EncryptorFake());
        $ruleLimiter = new RuleRateLimiter(
            [
                'fixed_window' => new FixedWindowPolicy($counters, new DecisionFactoryFake()),
                'sliding_window' => new SlidingWindowPolicy($counters, new DecisionFactoryFake()),
            ],
            $this->clock,
            new DecisionFactoryFake(),
            $this->logger
        );
        $this->limiter = new CacheRateLimiter($ruleLimiter, new RuleFactoryFake());
    }

    public function testARequestForMoreThanIsLeftIsGrantedTheRestAndUsesItUp(): void
    {
        self::assertSame(2, $this->limiter->take('guest_form', self::SUBJECT, 2, 4, 60));

        self::assertSame(2, $this->limiter->take('guest_form', self::SUBJECT, 5, 4, 60), 'Two of four were left.');
        self::assertSame(0, $this->limiter->take('guest_form', self::SUBJECT, 1, 4, 60), 'The grant was recorded.');
    }

    public function testALimitOfZeroGrantsEverythingAndCountsNothing(): void
    {
        self::assertSame(5, $this->limiter->take('guest_form', self::SUBJECT, 5, 0, 60));

        self::assertSame(0, $this->cache->loads + $this->cache->saves);
    }

    public function testARequestForNothingIsGrantedNothingWithoutReadingTheCache(): void
    {
        $this->limiter->take('guest_form', self::SUBJECT, 2, 4, 60);
        $loads = $this->cache->loads;
        $saves = $this->cache->saves;

        self::assertSame(0, $this->limiter->take('guest_form', self::SUBJECT, 0, 4, 60));

        self::assertSame([$loads, $saves], [$this->cache->loads, $this->cache->saves], 'The cache was not asked.');
    }

    public function testACacheThatFailsGrantsEverythingAndLogsOnceNamingOnlyTheBucket(): void
    {
        $this->cache->failure = new \RuntimeException(
            "Invalid id or tag 'HRYVINSKYI_RATE_LIMIT_GUEST_FORM_60_" . intdiv(self::MINUTE, 60) . '_'
            . strtoupper((new EncryptorFake())->hash(self::SUBJECT)) . "' : must use only [a-zA-Z0-9_]"
        );

        self::assertSame(5, $this->limiter->take('guest_form', self::SUBJECT, 5, 4, 60));
        self::assertSame(5, $this->limiter->take('guest_form', self::SUBJECT, 5, 4, 60));

        self::assertCount(1, $this->logger->records, 'One warning for the bucket, however often the cache fails.');
        $record = $this->logger->records[0];
        self::assertSame(LogLevel::WARNING, $record['level']);
        self::assertSame('guest_form', $record['context']['bucket'] ?? null);
        $logged = $record['message'] . json_encode($record['context'], JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString(self::SUBJECT, $logged);
        self::assertStringNotContainsString(
            strtoupper((new EncryptorFake())->hash(self::SUBJECT)),
            strtoupper($logged),
            'Not even the hash of the subject is logged.'
        );
        self::assertSame(\RuntimeException::class, $record['context']['failure'] ?? null, 'The kind of failure is.');
    }

    public function testEachBucketThatFailsIsLoggedOnceNamingItself(): void
    {
        $this->cache->failure = new \RuntimeException('The cache backend is gone.');

        $this->limiter->take('guest_form', self::SUBJECT, 1, 4, 60);
        $this->limiter->take('report', self::SUBJECT, 1, 4, 60);
        $this->limiter->take('report', self::SUBJECT, 1, 4, 60);
        $this->limiter->take('guest_form', self::SUBJECT, 1, 4, 60);

        self::assertSame(
            ['guest_form', 'report'],
            array_map(static fn (array $record): mixed => $record['context']['bucket'] ?? null, $this->logger->records)
        );
    }

    public function testAClockThatFailsGrantsEverythingLikeACacheThatFails(): void
    {
        $this->clock->failure = new \RuntimeException('No store to read the time zone of.');

        self::assertSame(5, $this->limiter->take('guest_form', self::SUBJECT, 5, 4, 60));

        self::assertSame(0, $this->cache->loads + $this->cache->saves, 'Nothing was counted.');
        self::assertSame(['guest_form'], array_column(array_column($this->logger->records, 'context'), 'bucket'));
    }

    public function testTheCacheHoldsNoPartOfTheSubject(): void
    {
        $this->limiter->take('guest_form', self::SUBJECT, 1, 4, 60);

        self::assertSame(
            ['HRYVINSKYI_RATE_LIMIT_GUEST_FORM_60_' . intdiv(self::MINUTE, 60) . '_'
                . strtoupper(hash_hmac('sha256', self::SUBJECT, EncryptorFake::KEY))],
            array_keys($this->cache->entries),
            'Apart from the bucket and the window, the key is the keyed hash of the subject and nothing else.'
        );
        self::assertSame(['1'], array_column($this->cache->entries, 'data'), 'The entry holds only the count.');
    }

    public function testACounterLivesOnlyUntilItsWindowEnds(): void
    {
        $this->clock->now = self::MINUTE + 45;

        $this->limiter->take('guest_form', self::SUBJECT, 1, 4, 60);

        self::assertSame([15], array_column($this->cache->entries, 'lifetime'));
        self::assertSame([['HRYVINSKYI_RATE_LIMIT']], array_column($this->cache->entries, 'tags'));
    }

    public function testALimitAboveTheLargestARuleHoldsIsNoLimitAndCountsNothing(): void
    {
        self::assertSame(3, $this->limiter->take('guest_form', self::SUBJECT, 3, PHP_INT_MAX, 60));

        self::assertSame(0, $this->cache->loads + $this->cache->saves, 'Nothing was counted.');
    }

    public function testAWindowAboveTheLongestARuleHoldsIsCountedAsTheLongest(): void
    {
        self::assertSame(3, $this->limiter->take('guest_form', self::SUBJECT, 3, 4, PHP_INT_MAX));

        self::assertSame(
            ['HRYVINSKYI_RATE_LIMIT_GUEST_FORM_2147483647_0_'
                . strtoupper(hash_hmac('sha256', self::SUBJECT, EncryptorFake::KEY))],
            array_keys($this->cache->entries)
        );
        self::assertSame(['3'], array_column($this->cache->entries, 'data'));
    }

    public function testABucketOfThirtyTwoCharactersIsAccepted(): void
    {
        self::assertTrue($this->limiter->hit('a' . str_repeat('b', 31), self::SUBJECT, 1, 60));
    }

    /**
     * @return array<string, array{string, int, int, int}>
     */
    public static function refusedArguments(): array
    {
        return [
            'a bucket of 33 characters' => ['a' . str_repeat('b', 32), 1, 1, 60],
            'a bucket that starts with a digit' => ['1guest', 1, 1, 60],
            'a bucket with a character outside its set' => ['guest-form', 1, 1, 60],
            'a bucket followed by a line break' => ["guest_form\n", 1, 1, 60],
            'a negative request' => ['guest_form', -1, 1, 60],
            'a negative limit' => ['guest_form', 1, -1, 60],
            'a window of no seconds' => ['guest_form', 1, 1, 0],
        ];
    }

    #[DataProvider('refusedArguments')]
    public function testArgumentsOutsideTheContractAreRefused(
        string $bucket,
        int $requested,
        int $limit,
        int $window
    ): void {
        $this->expectException(\InvalidArgumentException::class);

        $this->limiter->take($bucket, self::SUBJECT, $requested, $limit, $window);
    }
}
