<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Model;

use Hryvinskyi\RateLimit\Api\WindowCounterStoreInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Window counters kept in the platform's default cache
 *
 * The counters go through the default cache frontend itself, not through a cache type: switching a cache type off
 * in the admin, or cleaning one, cannot switch the limits off.
 *
 * The subject never enters the cache: the key holds a hash of it keyed with the installation's key, and the entry
 * holds only the count.
 *
 * A grant reads each counter it decides on once and writes one: `add()` saves the count its caller read plus the
 * amount, without reading the counter again. The store holds nothing between calls.
 *
 * Adding is not atomic. Reading a counter, adding to it and saving it are separate steps, so two requests at the same
 * moment can read the same count and one addition is lost.
 *
 * The lifetime the caller asks for is passed to the cache, which may keep the entry for less: the platform's Redis
 * cache backend keeps no entry longer than 30 days, and any backend may evict one. A counter the cache drops early is
 * forgotten, and the hits it held can be granted again.
 */
class CacheCounterStore implements WindowCounterStoreInterface
{
    public const CACHE_TAG = 'HRYVINSKYI_RATE_LIMIT';
    private const KEY_PREFIX = 'HRYVINSKYI_RATE_LIMIT';
    private const KEY_SEPARATOR = '_';
    private const COUNT = '/^[0-9]{1,18}\z/';

    /**
     * @param CacheInterface $cache
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    /**
     * @inheritDoc
     */
    public function count(string $bucket, string $subject, int $windowSeconds, int $window): int
    {
        return $this->stored($this->key($bucket, $subject, $windowSeconds, $window));
    }

    /**
     * @inheritDoc
     */
    public function add(
        string $bucket,
        string $subject,
        int $windowSeconds,
        int $window,
        int $counted,
        int $amount,
        int $lifetimeSeconds
    ): int {
        $count = $counted + $amount;
        $this->cache->save(
            (string) $count,
            $this->key($bucket, $subject, $windowSeconds, $window),
            [self::CACHE_TAG],
            $lifetimeSeconds
        );

        return $count;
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
    private function stored(string $key): int
    {
        // The cache answers false, not a string, for a key it does not hold
        $stored = (string) $this->cache->load($key);

        return preg_match(self::COUNT, $stored) === 1 ? (int) $stored : 0;
    }
}
