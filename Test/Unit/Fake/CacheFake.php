<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Unit\Fake;

use Magento\Framework\App\CacheInterface;

/**
 * The platform's application cache in memory: keeps each entry with its tags and lifetime, counts what was asked,
 * and throws the failure it is given on every read and write
 *
 * A key it does not hold reads as false, as the platform's cache answers. An identifier the platform's cache refuses
 * (anything but letters, digits and underscores) is refused here too, on every read and write, before anything else:
 * a test that goes through it proves its keys are ones the platform accepts.
 */
class CacheFake implements CacheInterface
{
    private const IDENTIFIER = '/^[a-zA-Z0-9_]+\z/';

    /**
     * @var array<string, array{data: string, tags: list<string>, lifetime: int|null}>
     */
    public array $entries = [];

    /**
     * @var int
     */
    public int $loads = 0;

    /**
     * @var int
     */
    public int $saves = 0;

    /**
     * @var \Exception|null
     */
    public ?\Exception $failure = null;

    /**
     * @return never
     */
    public function getFrontend()
    {
        throw new \LogicException('The limiter never reaches past the application cache.');
    }

    /**
     * @param string $identifier
     * @return string|false
     * @throws \Exception
     */
    public function load($identifier)
    {
        ++$this->loads;
        $this->refuseInvalid((string) $identifier);
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->entries[(string) $identifier]['data'] ?? false;
    }

    /**
     * @param string $data
     * @param string $identifier
     * @param list<string> $tags
     * @param int|null $lifeTime
     * @return bool
     * @throws \Exception
     */
    public function save($data, $identifier, $tags = [], $lifeTime = null)
    {
        ++$this->saves;
        $this->refuseInvalid((string) $identifier);
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $this->entries[(string) $identifier] = [
            'data' => (string) $data,
            'tags' => $tags,
            'lifetime' => $lifeTime === null ? null : (int) $lifeTime,
        ];

        return true;
    }

    /**
     * Refuse an identifier the platform's cache refuses; the platform throws an \Exception too
     *
     * @param string $identifier
     * @return void
     * @throws \InvalidArgumentException
     */
    private function refuseInvalid(string $identifier): void
    {
        if (preg_match(self::IDENTIFIER, $identifier) !== 1) {
            throw new \InvalidArgumentException('The cache refuses the identifier "' . $identifier . '".');
        }
    }

    /**
     * @param string $identifier
     * @return bool
     */
    public function remove($identifier)
    {
        unset($this->entries[(string) $identifier]);

        return true;
    }

    /**
     * @param list<string> $tags
     * @return bool
     */
    public function clean($tags = [])
    {
        $this->entries = [];

        return true;
    }
}
