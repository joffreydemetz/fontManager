<?php

/**
 * (c) Joffrey Demetz <joffrey.demetz@gmail.com>
 * 
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JDZ\FontManager\Exceptions;

use JDZ\FontManager\Exceptions\FontException;

/**
 * A family that no loaded catalog has.
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class FontNotAvailableException extends FontException
{
    protected string $errorMessage = 'Font not available';

    /** The message, plus a hint to prefetch when the catalogs were not loaded. */
    public function getFontError(): string
    {
        return parent::getFontError()
            . (false === $this->distantLoaded ? "\n" . 'Try to load with prefetch to check online availability' : '');
    }
}
