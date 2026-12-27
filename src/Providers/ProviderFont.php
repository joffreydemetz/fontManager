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
 * A font as a provider describes it.
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
final readonly class ProviderFont
{
    /**
     * @param array<string> $variants  The variant ids
     * @param array<string> $subsets
     * @param array<ProviderVariant> $fontVariants  Keyed by variant id; from infos() only
     */
    public function __construct(
        public string $id,
        public string $family,
        public string $version = '',
        public string $lastModified = '',
        public string $category = '',
        public array $variants = [],
        public array $subsets = [],
        public array $fontVariants = [],
    ) {}
}
