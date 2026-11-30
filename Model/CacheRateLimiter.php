<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Model;

use Hryvinskyi\Clock\Api\UtcClockInterface;
use Hryvinskyi\RateLimit\Api\RateLimiterInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Psr\Log\LoggerInterface;

/**
 * Fixed-window counters kept in the platform's default cache
 *
 * The counters go through the default cache frontend itself, not through a cache type: switching a cache type off
 * in the admin, or cleaning one, cannot switch the limits off. A counter lives until its window ends.
 *
 * It is approximate by design. Reading a counter, adding to it and saving it is not atomic, so two requests at the
 * same moment can both read the same count; under a flood the limit is passed by about as many requests as arrive
 * at the same instant, and a cache that evicts an entry forgets its count. That is enough for bounding how fast a
 * caller can make the store do work; it is not a ledger.
 *
 * The subject never enters the cache: the key holds a hash of it keyed with the installation's key, and the entry
 * holds only the count. The window comes from the UTC instant alone, not from a store's clock, which would resolve a
 * store on every call. When the cache or the clock fails, everything asked for is granted and one warning for each
 * bucket in the process names the bucket, never the subject.
 */
class CacheRateLimiter implements RateLimiterInterface
{
    public const CACHE_TAG = 'HRYVINSKYI_RATE_LIMIT';
    private const KEY_PREFIX = 'HRYVINSKYI_RATE_LIMIT';
    private const KEY_SEPARATOR = '_';
    private const BUCKET = '/^[a-z][a-z0-9_]{0,31}\z/';
    private const COUNT = '/^[0-9]{1,18}\z/';

    /**
     * @var array<string, true> the buckets whose failure was logged
     */
    private array $failuresLogged = [];

    /**
     * @param CacheInterface $cache
     * @param EncryptorInterface $encryptor
     * @param UtcClockInterface $clock
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly EncryptorInterface $encryptor,
        private readonly UtcClockInterface $clock,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function take(string $bucket, string $subject, int $requested, int $limit, int $windowSeconds): int
    {
        if (preg_match(self::BUCKET, $bucket) !== 1) {
            throw new \InvalidArgumentException('A rate limit bucket is a lower-case code of up to 32 characters.');
        }
        if ($requested < 0 || $limit < 0 || $windowSeconds < 1) {
            throw new \InvalidArgumentException(
                'A rate limit request and limit are 0 or more, its window one second or more.'
            );
        }
        if ($limit === 0 || $requested === 0) {
            return $requested;
        }

        try {
            $now = $this->clock->now()->getTimestamp();
            $window = intdiv($now, $windowSeconds);
            $key = $this->key($bucket, $subject, $windowSeconds, $window);
            $used = $this->count($key);
            $granted = max(0, min($requested, $limit - $used));
            if ($granted > 0) {
                $this->cache->save(
                    (string) ($used + $granted),
                    $key,
                    [self::CACHE_TAG],
                    ($window + 1) * $windowSeconds - $now
                );
            }

            return $granted;
        } catch (\Exception $exception) {
            $this->logFailure($bucket, $exception);

            return $requested;
        }
    }

    /**
     * @inheritDoc
     */
    public function hit(string $bucket, string $subject, int $limit, int $windowSeconds): bool
    {
        return $this->take($bucket, $subject, 1, $limit, $windowSeconds) === 1;
    }

    /**
     * The cache key of one subject's counter in one window
     *
     * @param string $bucket
     * @param string $subject
     * @param int $windowSeconds
     * @param int $window
     * @return string
     */
    private function key(string $bucket, string $subject, int $windowSeconds, int $window): string
    {
        return implode(self::KEY_SEPARATOR, [
            self::KEY_PREFIX,
            strtoupper($bucket),
            (string) $windowSeconds,
            (string) $window,
            strtoupper($this->encryptor->hash($subject)),
        ]);
    }

    /**
     * The count kept under a key; 0 when there is none or it is not a count
     *
     * @param string $key
     * @return int
     */
    private function count(string $key): int
    {
        // The cache answers false, not a string, for a key it does not hold
        $stored = (string) $this->cache->load($key);

        return preg_match(self::COUNT, $stored) === 1 ? (int) $stored : 0;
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
