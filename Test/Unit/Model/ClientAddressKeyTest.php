<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Model;

use Hryvinskyi\RateLimit\Model\ClientAddressKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A client is limited by its IPv4 address or by the /64 network of its IPv6 address; anything else is its own key
 */
class ClientAddressKeyTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function addresses(): array
    {
        return [
            'an IPv6 address keys by its /64 network' => ['2001:db8:1:2:3::9', '2001:db8:1:2::/64'],
            'an IPv4 address mapped into IPv6 keys as that IPv4 address' => ['::ffff:192.0.2.7', '192.0.2.7'],
            'an IPv4 address keys as itself' => ['192.0.2.7', '192.0.2.7'],
            'a string that is no address stays as it is' => ['unknown', 'unknown'],
        ];
    }

    #[DataProvider('addresses')]
    public function testAnAddressIsKeyedByWhatOneClientHolds(string $address, string $key): void
    {
        self::assertSame($key, (new ClientAddressKey())->of($address));
    }
}
