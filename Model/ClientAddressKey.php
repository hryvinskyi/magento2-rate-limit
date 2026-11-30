<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Model;

use Hryvinskyi\RateLimit\Api\ClientAddressKeyInterface;

/**
 * Keys a client by its IPv4 address or by the /64 network of its IPv6 address
 */
class ClientAddressKey implements ClientAddressKeyInterface
{
    private const IPV4_MAPPED_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    /**
     * @inheritDoc
     */
    public function of(string $address): string
    {
        $packed = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? inet_pton($address) : false;
        if ($packed === false || strlen($packed) !== 16) {
            return $address;
        }
        if (str_starts_with($packed, self::IPV4_MAPPED_PREFIX)) {
            $ipv4 = inet_ntop(substr($packed, 12));

            return $ipv4 === false ? $address : $ipv4;
        }
        $network = inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8));

        return $network === false ? $address : $network . '/64';
    }
}
