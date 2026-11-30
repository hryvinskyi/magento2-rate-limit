<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\RateLimit\Test\Integration\Fixture;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Cache\TypeListInterface;

/**
 * Cleans every cache type and switches every one off for one test, then puts each state back as it was found
 *
 * The states are changed in this process only and never persisted, so the installation's own settings stay as
 * they are.
 */
class CacheTypesOff
{
    /**
     * @var array<string, bool>
     */
    private array $wasEnabled = [];

    /**
     * @param StateInterface $state
     * @param TypeListInterface $types
     */
    public function __construct(
        private readonly StateInterface $state,
        private readonly TypeListInterface $types
    ) {
    }

    /**
     * Clean every cache type while it is still on, then switch every one off
     *
     * A type that is off ignores a clean, so the order matters.
     *
     * @return list<string> the codes of the types switched off
     */
    public function cleanAndSwitchOff(): array
    {
        $codes = [];
        foreach (array_keys($this->types->getTypes()) as $code) {
            $code = (string) $code;
            $codes[] = $code;
            $this->types->cleanType($code);
            $this->wasEnabled[$code] = (bool) $this->state->isEnabled($code);
            $this->state->setEnabled($code, false);
        }

        return $codes;
    }

    /**
     * Put every type's state back
     *
     * @return void
     */
    public function restore(): void
    {
        foreach ($this->wasEnabled as $code => $enabled) {
            $this->state->setEnabled($code, $enabled);
        }
        $this->wasEnabled = [];
    }
}
