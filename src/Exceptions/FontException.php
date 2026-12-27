<?php

declare(strict_types=1);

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

    /** @var array<string>|null */
    protected ?array $fontSubsets = null;

    protected bool $distantLoaded = false;

    /**
     * Whether the providers' catalogs were loaded when it was thrown.
     */
    public function setDistantLoaded(bool $distantLoaded = true): static
    {
        $this->distantLoaded = $distantLoaded;
        return $this;
    }

    /**
     * The font asked for, shown by getFontError().
     *
     * @param array<string>|null $fontSubsets
     */
    public function setFontData(
        string $fontFamily,
        string|int|null $fontWeight = null,
        ?string $fontStyle = null,
        ?string $fontVariant = null,
        ?array $fontSubsets = null,
    ): static {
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
        return $this->errorMessage . ' .. '
            . $this->message
            . "\n" . implode(' - ', $data);
    }
}
