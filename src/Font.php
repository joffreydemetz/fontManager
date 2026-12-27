<?php

/**
 * (c) Joffrey Demetz <joffrey.demetz@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JDZ\FontManager;

use JDZ\FontManager\FontVariant;
use JDZ\FontManager\Exceptions\FontException;
use JDZ\FontManager\Exceptions\VariantNotAvailableException;

/**
 * A font family: its catalog data and its installed variants (FontVariant).
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class Font implements \JsonSerializable
{
    private string $id = '';
    private string $family = '';
    private string $category = '';
    private string $version = '';
    private string $lastModified = '';
    private bool $local = false;
    private array $subsets = [];
    private array $variants = [];

    private string $basePath = '';
    private bool $installed = false;
    private array $fontVariants = [];

    /**
     * The non-empty properties, variants included.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): mixed
    {
        $data = [];
        $data['id'] = $this->id;
        $data['family'] = $this->family;

        if ('' !== $this->category) {
            $data['category'] = $this->category;
        }

        if ('' !== $this->version) {
            $data['version'] = $this->version;
        }

        if ('' !== $this->lastModified) {
            $data['lastModified'] = $this->lastModified;
        }

        if (true === $this->local) {
            $data['local'] = $this->local;
        }

        if (true === $this->installed) {
            $data['installed'] = $this->installed;
        }

        if (!empty($this->subsets)) {
            $data['subsets'] = $this->subsets;
        }

        if (!empty($this->variants)) {
            $data['variants'] = $this->variants;
        }

        if (!empty($this->fontVariants)) {
            $data['fontVariants'] = $this->fontVariants;
        }

        return $data;
    }

    /** The fonts folder (a trailing slash is dropped). */
    public function setBasePath(string $path): self
    {
        $path = rtrim($path, '/');
        $this->basePath = $path;
        return $this;
    }

    /** Whether the font is not from a provider; sets it when given. */
    public function isLocal(?bool $local = null): bool
    {
        if (null !== $local) {
            $this->local = $local;
        }
        return $this->local;
    }

    /** Whether the font has an installed variant; sets it when given. */
    public function isInstalled(?bool $installed = null): bool
    {
        if (null !== $installed) {
            $this->installed = $installed;
        }
        return $this->installed;
    }

    /**
     * Sets the known properties from an array (a YAML index); other keys are ignored.
     *
     * @param array<string, mixed> $data
     */
    public function sets(array $data): self
    {
        foreach ($data as $key => $value) {
            if (\property_exists($this, $key)) {
                $this->$key = $value;
            }
        }

        return $this;
    }

    /** The id, made from the family when empty (lower case, spaces to dashes). */
    public function getId(): string
    {
        $this->checkId();

        return $this->id;
    }

    /** The family name. */
    public function getFamily(): string
    {
        return $this->family;
    }

    /** The folder of the font (fonts folder / id). */
    public function getPath(): string
    {
        return $this->basePath . '/' . $this->id;
    }

    /**
     * The variants on disk, keyed by variant id.
     *
     * @return array<string, FontVariant>
     */
    public function getFontVariants(): array
    {
        return $this->fontVariants;
    }

    /**
     * The variant ids the font has (installed or not).
     *
     * @return array<string>
     */
    public function getAvailableVariants(): array
    {
        return \array_values($this->variants);
    }

    /**
     * The variant ids on disk.
     *
     * @return array<string>
     */
    public function getInstalledVariants(): array
    {
        return \array_keys($this->fontVariants);
    }

    /** Makes the id from the family when it is empty. */
    public function checkId(): self
    {
        if ('' === $this->id && '' !== $this->family) {
            $this->id = str_replace(' ', '-', $this->family);
            $this->id = strtolower($this->id);
        }

        return $this;
    }

    /**
     * Whether the font has every subset asked for (a font with no subset listed accepts any).
     *
     * @param array<string> $subsets
     * @throws FontException  for the first subset it does not have
     */
    public function checkAvailableSubsets(array $subsets): void
    {
        // no subsets .. could be glyphs or icons in the font
        if (empty($this->subsets)) {
            return;
        }

        foreach ($subsets as $subset) {
            if (!in_array($subset, $this->subsets)) {
                // a FontException, as FontsDb::check() documents (it was a plain \Exception)
                throw new FontException('Subset ' . $subset . ' is not available');
            }
        }
    }

    /** Adds a variant id to the available ones. */
    public function addVariant(string $id): self
    {
        if (!in_array($id, $this->variants)) {
            $this->variants[] = $id;
        }
        return $this;
    }

    /** Whether the font has this variant id (installed or not). */
    public function hasVariant(string $id): bool
    {
        return in_array($id, $this->variants);
    }

    /** Adds a variant on disk (its folder is set under the font folder). */
    public function addFontVariant(FontVariant $fontVariant): self
    {
        $fontVariant->setBasePath($this->getPath());

        $id = $fontVariant->getId();

        $this->addVariant($id);

        $this->fontVariants[$id] = $fontVariant;

        return $this;
    }

    /** Whether at least one variant is installed. */
    public function hasFontVariants(): bool
    {
        foreach ($this->fontVariants as $fontVariant) {
            if (true === $fontVariant->isInstalled()) {
                return true;
            }
        }
        return false;
    }

    /** Whether this variant is on disk. */
    public function hasFontVariant(string $id): bool
    {
        return isset($this->fontVariants[$id]);
    }

    /**
     * A variant on disk.
     *
     * @throws VariantNotAvailableException  when it is not
     */
    public function getFontVariant(string $id): FontVariant
    {
        if (isset($this->fontVariants[$id])) {
            return $this->fontVariants[$id];
        }
        throw (new VariantNotAvailableException())
          ->setFontData($this->family, null, null, $id)
          ->setAvailableVariants($this->getAvailableVariants());
    }

    /**
     * One variant as used by a stylesheet: id, family, version, local, style, weight, display, files (paths).
     *
     * @throws VariantNotAvailableException
     */
    public function toFont(string $variantId): object
    {
        $data = $this->getFontVariant($variantId)->toFont();
        $data->id = $this->id;
        if (!$data->family) {
            $data->family = $this->family;
        }
        $data->version = $this->version;
        $data->local = $this->local;
        return $data;
    }

    /**
     * The content of the font's font.yml.
     *
     * @return array<string, mixed>
     */
    public function toFile(): array
    {
        $data = [];
        $data['id'] = $this->id;
        $data['family'] = $this->family;

        if (true === $this->local) {
            $data['local'] = $this->local;
        }

        if ('' !== $this->category) {
            $data['category'] = $this->category;
        }

        if ('' !== $this->version) {
            $data['version'] = $this->version;
        }

        if ('' !== $this->lastModified) {
            $data['lastModified'] = $this->lastModified;
        }

        return $data;
    }

    /**
     * The entry of the font in fonts.yml.
     *
     * @return array<string, mixed>
     */
    public function toStorage(): array
    {
        $data = [];

        if (true === $this->local) {
            $data['local'] = $this->local;
        }

        $data['id'] = $this->id;
        $data['family'] = $this->family;
        $data['category'] = $this->category;
        $data['version'] = $this->version;
        $data['lastModified'] = $this->lastModified;
        $data['variants'] = \array_values($this->variants);

        if ($this->subsets) {
            $data['subsets'] = \array_values($this->subsets);
        }

        return $data;
    }
}
