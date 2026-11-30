<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Api;

/**
 * The subject a client's address is rate limited under
 *
 * @api
 */
interface ClientAddressKeyInterface
{
    /**
     * The key a client address is limited under
     *
     * An IPv4 address keys as itself, an IPv4 address mapped into IPv6 as that IPv4 address, an IPv6 address as its
     * /64 network (`2001:db8:1:2::/64`), and anything that is not an IP address as it is.
     *
     * One IPv6 subscriber is usually given a whole /64, so keying each of its addresses would hand one client
     * billions of allowances.
     *
     * @param string $address
     * @return string
     */
    public function of(string $address): string;
}
