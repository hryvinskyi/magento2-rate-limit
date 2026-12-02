<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Model;

use Hryvinskyi\RateLimit\Model\CacheCounterStore;
use Hryvinskyi\RateLimit\Test\Unit\Fake\CacheFake;
use Hryvinskyi\RateLimit\Test\Unit\Fake\EncryptorFake;
use PHPUnit\Framework\TestCase;

/**
 * A counter reads back only what is a count, and an addition writes the count its caller read plus the amount, with no
 * read of its own
 */
class CacheCounterStoreTest extends TestCase
{
    public function testAnAdditionSavesTheCountItsCallerReadPlusTheAmountWithoutReadingTheCache(): void
    {
        $cache = new CacheFake();
        $store = new CacheCounterStore($cache, new EncryptorFake());

        $store->add('guest_form', '203.0.113.77', 60, 29908800, 3, 4, 60);

        self::assertSame(['7'], array_column($cache->entries, 'data'));
        self::assertSame([0, 1], [$cache->loads, $cache->saves], 'A grant costs only the read its caller made.');
    }

    public function testAnEntryThatIsNotACountReadsAsNothing(): void
    {
        $cache = new CacheFake();
        $store = new CacheCounterStore($cache, new EncryptorFake());
        $store->add('guest_form', '203.0.113.77', 60, 29908800, 0, 7, 60);
        self::assertSame(7, $store->count('guest_form', '203.0.113.77', 60, 29908800));
        $key = (string) array_key_first($cache->entries);

        $cache->save('7x', $key, ['HRYVINSKYI_RATE_LIMIT'], 60);

        self::assertSame(0, $store->count('guest_form', '203.0.113.77', 60, 29908800));
    }
}
