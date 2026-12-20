<?php

/**
 * (c) Joffrey Demetz <joffrey.demetz@gmail.com>
 * 
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JDZ\FontManager\Exceptions;

/**
 * A font that cannot be installed or used; getFontError() says which.
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class FontException extends \Exception
{
    protected string $errorMessage = 'Font Error';
    protected string $fontFamily = '';
    protected string|int|null $fontWeight = null;
    protected ?string $fontStyle = null;
    protected ?string $fontVariant = null;
    protected ?array $fontSubsets = null;
    protected bool $distantLoaded = false;

    /**
     * Whether the providers' catalogs were loaded when it was thrown.
     *
     * @return $this
     */
    public function setDistantLoaded(bool $distantLoaded = true)
    {
        $this->distantLoaded = $distantLoaded;
        return $this;
    }

    /**
     * The font asked for, shown by getFontError().
     *
     * @param array<string>|null $fontSubsets
     * @return $this
     */
    public function setFontData(
        string $fontFamily,
        ?string $fontWeight = null,
        ?string $fontStyle = null,
        ?string $fontVariant = null,
        ?array $fontSubsets = null
    ) {
        $this->fontFamily = $fontFamily;
        $this->fontWeight = $fontWeight;
        $this->fontStyle = $fontStyle;
        $this->fontVariant = $fontVariant;
        $this->fontSubsets = $fontSubsets;
        return $this;
    }

    /** The message with the font asked for, one line per detail. */
    public function getFontError(): string
    {
        $data = [];
        $data[] = 'Font: ' . $this->fontFamily;
        if ($this->fontWeight) {
            $data[] = 'Weight: ' . $this->fontWeight;
        }
        if ($this->fontStyle) {
            $data[] = 'Style: ' . $this->fontStyle;
        }
        if ($this->fontVariant) {
            $data[] = 'Variant: ' . $this->fontVariant;
        }
        if ($this->fontSubsets) {
            $data[] = 'Subsets: ' . implode(',', $this->fontSubsets);
        }
        // $data always holds the family line (the empty-list branch could not happen)
        return $this->errorMessage . ' .. '
            . $this->message
            . "\n" . implode(' - ', $data);
    }
}
