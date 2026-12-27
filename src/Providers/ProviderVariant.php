<?php

declare(strict_types=1);

/**
 * (c) Joffrey Demetz <joffrey.demetz@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JDZ\FontManager\Providers;

/**
 * A variant as a provider describes it, with its remote files.
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
final readonly class ProviderVariant
{
    /**
     * @param array<string, string> $files  The URL of each file, keyed by format
     */
    public function __construct(
        public string $id,
        public string $style = 'normal',
        public string $weight = '',
        public string $display = 'swap',
        public array $files = [],
    ) {}
}
