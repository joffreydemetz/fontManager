<?php

declare(strict_types=1);

/**
 * (c) Joffrey Demetz <joffrey.demetz@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JDZ\FontManager;

/**
 * An installed variant as a stylesheet needs it (FontsDb::get()).
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
final readonly class FontFace
{
    /**
     * @param string $id  The font id (the variant id when it comes from FontVariant::toFont())
     * @param array<string, string> $files  The path of each file, keyed by format
     */
    public function __construct(
        public string $id,
        public string $family,
        public string $style,
        public string $weight,
        public string $display,
        public array $files,
        public string $version = '',
        public bool $local = false,
    ) {}
}
