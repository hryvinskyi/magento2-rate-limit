<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Fake;

use Magento\Framework\Encryption\EncryptorInterface;

/**
 * The installation's keyed hash, with a key of the test's own, and nothing else of the encryptor
 */
class EncryptorFake implements EncryptorInterface
{
    public const KEY = 'test installation key';

    /**
     * @param string $data
     * @return string
     */
    public function hash($data)
    {
        return hash_hmac('sha256', (string) $data, self::KEY);
    }

    /**
     * @param string $password
     * @param bool|int|string $salt
     * @return never
     */
    public function getHash($password, $salt = false)
    {
        throw new \LogicException('Not used here.');
    }

    /**
     * @param string $password
     * @param string $hash
     * @return never
     */
    public function validateHash($password, $hash)
    {
        throw new \LogicException('Not used here.');
    }

    /**
     * @param string $password
     * @param string $hash
     * @return never
     */
    public function isValidHash($password, $hash)
    {
        throw new \LogicException('Not used here.');
    }

    /**
     * @param string $hash
     * @param bool $validateCount
     * @return never
     */
    public function validateHashVersion($hash, $validateCount = false)
    {
        throw new \LogicException('Not used here.');
    }

    /**
     * @param string $data
     * @return never
     */
    public function encrypt($data)
    {
        throw new \LogicException('Not used here.');
    }

    /**
     * @param string $data
     * @return never
     */
    public function decrypt($data)
    {
        throw new \LogicException('Not used here.');
    }

    /**
     * @param string $key
     * @return never
     */
    public function validateKey($key)
    {
        throw new \LogicException('Not used here.');
    }
}
