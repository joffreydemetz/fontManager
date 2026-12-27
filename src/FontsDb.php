<?php

declare(strict_types=1);

/**
 * (c) Joffrey Demetz <joffrey.demetz@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JDZ\FontManager;

use JDZ\FontManager\Exceptions\FontException;
use JDZ\FontManager\Exceptions\FontNotAvailableException;
use JDZ\FontManager\Exceptions\VariantNotAvailableException;
use JDZ\FontManager\Providers\ProviderInterface;
use Symfony\Component\Yaml\Yaml;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A local web-font folder indexed in YAML (fonts.yml, one font.yml per font and per
 * variant), filled from remote providers.
 *
 * load() and install() create a missing woff / woff2 with pyftsubset when a variant has its
 * ttf; the queries (isAvailable(), isInstalled(), has(), get(), check()) only look.
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class FontsDb
{
    /** The mode of the font files and indexes written: readable data, not executables. */
    public const FILE_MODE = 0644;

    private string $fontsPath;

    /** @var array<string> */
    private array $formats;

    /** @var list<ProviderInterface> */
    private array $providers = [];

    /** @var array<string, Font> keyed by font id */
    private array $fonts = [];

    private bool $distantLoaded = false;
    private bool $loaded = false;

    /**
     * @param string $fontsPath  The fonts folder (it must exist when load() runs)
     * @param array<string> $formats  The formats every installed variant must have
     */
    public function __construct(string $fontsPath, array $formats = ['ttf', 'woff2', 'woff'])
    {
        $fontsPath = str_replace('\\', '/', $fontsPath);
        $this->fontsPath = rtrim($fontsPath, '/');

        $this->formats = $formats;
    }

    /**
     * Saves the index, once it was loaded. A failed save is a warning: an exception thrown
     * out of a destructor is a fatal error at shutdown.
     */
    public function __destruct()
    {
        if (true === $this->loaded) {
            try {
                $this->save();
            } catch (\Throwable $e) {
                \trigger_error('The fonts index could not be saved: ' . $e->getMessage(), \E_USER_WARNING);
            }
        }
    }

    /**
     * Adds a remote catalog; install() asks them in the order added.
     */
    public function addProvider(ProviderInterface $provider): self
    {
        $this->providers[] = $provider;
        return $this;
    }

    /**
     * Reads the index and the font folders, creating the missing woff / woff2; with $prefetch, also the providers' catalogs, then saves.
     *
     * @throws \RuntimeException  when the fonts folder does not exist
     * @throws \Exception  when a YAML file cannot be parsed
     */
    public function load(bool $prefetch = false): self
    {
        if (!\is_dir($this->fontsPath)) {
            throw new \RuntimeException('Fonts folder not found in ' . $this->fontsPath);
        }

        $this->loadFromYml();
        $this->loadFromFolder();
        $this->loaded = true;

        if (true === $prefetch) {
            $this->loadDistantFonts(true);
        }

        return $this;
    }

    /**
     * Merges the providers' catalogs into the known fonts (once per instance).
     */
    public function loadDistantFonts(bool $save = false): self
    {
        $this->loadFromProviders();

        if (true === $save) {
            $this->save();
        }

        return $this;
    }

    /**
     * check if a font is available
     * - font exists in local database
     * - variant is available
     * - subsets are available
     *
     * @param array<string>|null $subsets
     */
    public function isAvailable(string $family, string|int|null $weight = null, ?string $style = null, ?array $subsets = null): bool
    {
        list($family, $id, $weight, $style, $variantId, $subsets) = $this->parseQueryParams($family, $weight, $style, $subsets);

        // font not in local database
        if (!isset($this->fonts[$id])) {
            return false;
        }

        // variant not available
        if (false === $this->fonts[$id]->hasVariant($variantId)) {
            return false;
        }

        try {
            $this->fonts[$id]->checkAvailableSubsets($subsets);
        } catch (\Throwable $e) {
            // font not available with one of the requested subsets
            return false;
        }

        return true;
    }

    /**
     * check if a font is installed
     * - is available
     *   - font exists in local database
     *   - variant is available
     *   - subsets are available
     * - font variant exists
     * - font variant is installed
     *
     * @param array<string>|null $subsets
     */
    public function isInstalled(string $family, string|int|null $weight = null, ?string $style = null, ?array $subsets = null): bool
    {
        if (false === $this->isAvailable($family, $weight, $style, $subsets)) {
            return false;
        }

        list($family, $id, $weight, $style, $variantId, $subsets) = $this->parseQueryParams($family, $weight, $style, $subsets);

        // font variant not available
        if (false === $this->fonts[$id]->hasVariant($variantId)) {
            return false;
        }

        // font variant not installed
        if (false === $this->fonts[$id]->hasFontVariant($variantId)) {
            return false;
        }

        // check if the font variant is installed properly
        try {
            $this->fonts[$id]->getFontVariant($variantId)->check($this->formats);
        } catch (\Throwable $e) {
            return false;
        }

        // font variant not completely installed
        if (false === $this->fonts[$id]->getFontVariant($variantId)->isInstalled()) {
            return false;
        }

        return true;
    }

    /**
     * Check if requested font variant is available and installed
     *
     * @param array<string>|null $subsets
     * @throws  FontException
     */
    public function check(string $family, string|int|null $weight = null, ?string $style = null, ?array $subsets = null): void
    {
        list($family, $id, $weight, $style, $variantId, $subsets) = $this->parseQueryParams($family, $weight, $style, $subsets);

        // font not in local database
        if (!isset($this->fonts[$id])) {
            throw (new FontNotAvailableException())
              ->setDistantLoaded($this->distantLoaded)
              ->setFontData($family, $weight, $style, $variantId, $subsets);
        }

        // font variant is not available
        if (false === $this->isAvailable($family, $weight, $style, $subsets)) {
            throw (new VariantNotAvailableException())
              ->setFontData($family, $weight, $style, $variantId, $subsets)
              ->setAvailableVariants($this->fonts[$id]->getAvailableVariants());
        }

        $installed = $this->isInstalled($family, $weight, $style, $subsets);

        $this->fonts[$id]->checkAvailableSubsets($subsets);

        if (false === $installed) {
            throw (new FontException('Font variant is not installed but is available'))
              ->setFontData($family, $weight, $style, $variantId, $subsets);
        }

        // check the font variant files
        // @throws FontException when a required file is missing
        $this->fonts[$id]->getFontVariant($variantId)->check($this->formats);
    }

    /**
     * Install a font
     * - check if the font is already installed
     * - create the formats it lacks, when it has its ttf
     * - ignore local fonts
     * - fetch font infos from providers
     * - check if the variant is available
     * - copy the font files
     * - check evrything is ok
     * - save the YML files
     * A provider file location that is not https:// is refused before anything is copied.
     *
     * @param array<string>|null $subsets
     * @throws FontException
     */
    public function install(string $family, string|int|null $weight = null, ?string $style = null, ?array $subsets = null): void
    {
        // already installed
        try {
            $this->check($family, $weight, $style, $subsets);
            return;
        } catch (\Throwable $e) {
        }

        list($family, $id, $weight, $style, $variantId, $subsets) = $this->parseQueryParams($family, $weight, $style, $subsets);

        // its ttf is there but a format is missing: its conversion failed at load(), or needs
        // these subsets. No provider is needed for that
        if ($this->isAvailable($family, $weight, $style, $subsets) && $this->fonts[$id]->hasFontVariant($variantId)) {
            try {
                $this->complete($this->fonts[$id], $this->fonts[$id]->getFontVariant($variantId), $subsets);
                return;
            } catch (FontException) {
                // no ttf, or pyftsubset is not there: the provider's files may do
            }
        }

        // unknown locally: ask the providers once before giving up
        if (!isset($this->fonts[$id]) && false === $this->distantLoaded) {
            $this->loadDistantFonts();
        }

        if (!isset($this->fonts[$id])) {
            throw (new FontNotAvailableException('Font is not available via any provider ..'))
              ->setDistantLoaded(true)
              ->setFontData($family, $weight, $style, $variantId, $subsets);
        }

        $font = $this->fonts[$id];

        // local font cannot be installed
        if (true === $font->isLocal()) {
            throw (new FontException('Font is local and cannot be installed ..'))
              ->setFontData($family, $weight, $style, $variantId, $subsets);
        }

        // a subset the font does not have
        $font->checkAvailableSubsets($subsets);

        $infos = false;

        foreach ($this->providers as $provider) {
            if (false !== ($infos = $provider->infos($id, $family))) {
                break;
            }
        }

        if (false === $infos) {
            throw (new FontNotAvailableException('Font is not available via any provider ..'))
              ->setDistantLoaded($this->distantLoaded)
              ->setFontData($family, $weight, $style, $variantId, $subsets);
        }

        if (!isset($infos->fontVariants[$variantId])) {
            throw (new VariantNotAvailableException())
              ->setFontData($family, $weight, $style, $variantId, $subsets)
              ->setAvailableVariants($this->fonts[$id]->getAvailableVariants());
        }

        $variantData = $infos->fontVariants[$variantId];
        $distantId = $variantData->id ?: $this->formatVariantId($variantData->weight, $variantData->style);

        if ($font->hasFontVariant($distantId)) {
            $fontVariant = $font->getFontVariant($distantId);
        } else {
            $fontVariant = (new FontVariant())->sets([
                'id' => $distantId,
                'family' => $font->getFamily(),
                'style' => $variantData->style,
                'weight' => $variantData->weight,
                'display' => $variantData->display,
            ]);
            // the conversion below reads the ttf from the variant's folder
            $fontVariant->setBasePath($font->getPath());
        }

        // https:// only, checked before anything is copied: a spoofed provider answer naming
        // a local path or file:// would copy a local file into the fonts folder
        foreach ($variantData->files as $ext => $distFile) {
            if (in_array($ext, $this->formats) && false === $fontVariant->hasFile($ext) && false === $this->isAllowedSource($distFile)) {
                throw (new FontException('Font file refused, it is not an https:// URL: ' . $distFile))
                  ->setFontData($family, $weight, $style, $variantId, $subsets);
            }
        }

        // copy necessary distant files
        foreach ($variantData->files as $ext => $distFile) {
            if (!in_array($ext, $this->formats)) {
                continue;
            }

            if (true === $fontVariant->hasFile($ext)) {
                continue;
            }

            $filename = $font->getId() . '-' . $fontVariant->getId() . '.' . $ext;
            $path = $this->fontsPath . '/' . $font->getId() . '/' . $fontVariant->getId() . '/' . $filename;

            $fs = new Filesystem();
            $fs->copy($distFile, $path);
            $fs->chmod($path, self::FILE_MODE);
            $fontVariant->addFile($ext, $filename);
        }

        $this->complete($font, $fontVariant, $subsets);

        $font->addFontVariant($fontVariant);
        $fontVariant->isInstalled(true);
        $font->isInstalled(true);

        $this->save();
    }

    /**
     * An installed variant: its properties and the path of each file. False when it is not
     * installed (see has()).
     *
     * @param array<string>|null $subsets
     */
    public function get(string $family, string|int|null $weight = null, ?string $style = null, ?array $subsets = null): FontFace|false
    {
        if (false === $this->has($family, $weight, $style, $subsets)) {
            return false;
        }

        list($family, $id, $weight, $style, $variantId, $subsets) = $this->parseQueryParams($family, $weight, $style, $subsets);

        return $this->fonts[$id]->toFont($variantId);
    }

    /**
     * Whether the font variant is installed (see isInstalled()).
     *
     * @param array<string>|null $subsets
     */
    public function has(string $family, string|int|null $weight = null, ?string $style = null, ?array $subsets = null): bool
    {
        list($family, $id, $weight, $style, $variantId, $subsets) = $this->parseQueryParams($family, $weight, $style, $subsets);

        if (!isset($this->fonts[$id])) {
            return false;
        }

        if (false === $this->isInstalled($family, $weight, $style, $subsets)) {
            return false;
        }

        return true;
    }

    /**
     * Writes fonts.yml and the font.yml of every installed font and variant.
     *
     * @throws \Exception  when a file cannot be written
     */
    public function save(): void
    {
        $fonts = [];
        foreach ($this->fonts as $font) {
            if (false === $font->isInstalled()) {
                continue;
            }

            $fonts[] = $font;

            $this->dumpYaml($this->fontsPath . '/' . $font->getId() . '/font.yml', $font->toFile());

            foreach ($font->getFontVariants() as $variant) {
                if (false === $variant->isInstalled()) {
                    continue;
                }

                $this->dumpYaml($this->fontsPath . '/' . $font->getId() . '/' . $variant->getId() . '/font.yml', $variant->toFile());
            }
        }

        $fonts = \array_map(fn($font) => $font->toStorage(), $fonts);

        $this->dumpYaml($this->fontsPath . '/fonts.yml', $fonts);
    }

    private function loadFromYml(): void
    {
        foreach ($this->getYaml($this->fontsPath . '/fonts.yml') as $font) {
            $this->createFont((array) $font);
        }
    }

    private function loadFromFolder(): void
    {
        foreach (new \DirectoryIterator($this->fontsPath . '/') as $folderFI) {
            if (true === $folderFI->isDot() || false === $folderFI->isDir()) {
                continue;
            }

            $fontData = $this->getYaml($folderFI->getPathname() . '/font.yml');

            if (empty($fontData)) {
                continue;
            }

            $font = $this->createFont($fontData);

            foreach (new \DirectoryIterator($folderFI->getPathname() . '/') as $fontFI) {
                if (true === $fontFI->isDot() || false === $fontFI->isDir()) {
                    continue;
                }

                $variantData = $this->getYaml($fontFI->getPathname() . '/font.yml');

                if (empty($variantData)) {
                    continue;
                }

                $variant = (new FontVariant())->sets([
                    'id' => $variantData['id'] ?? '',
                    'family' => $variantData['family'] ?? $font->getFamily(),
                    'style' => $variantData['style'] ?? '',
                    'weight' => $variantData['weight'] ?? '',
                    'display' => $variantData['display'] ?? '',
                ]);

                if ('' === $variant->getId()) {
                    $face = $variant->toFont();
                    $variant->sets(['id' => $this->formatVariantId($face->weight, $face->style)]);
                }

                foreach (new \DirectoryIterator($fontFI->getPathname() . '/') as $variantFI) {
                    if (true === $variantFI->isDot() || true === $variantFI->isDir() || 'font.yml' === $variantFI->getFilename()) {
                        continue;
                    }
                    $variant->addFile($variantFI->getExtension(), $variantFI->getFilename());
                }

                $font->addFontVariant($variant);

                try {
                    $this->complete($font, $variant);
                    $font->isInstalled(true);
                } catch (FontException) {
                    // incomplete: check() says what is missing
                }
            }

            $this->fonts[$font->getId()] = $font;
        }
    }

    private function loadFromProviders(): void
    {
        if (true === $this->distantLoaded) {
            return;
        }

        foreach ($this->providers as $provider) {
            foreach ($provider->list() as $fontData) {
                $font = $this->fonts[$fontData->id] ?? $this->createFont([
                    'id' => $fontData->id,
                    'family' => $fontData->family,
                    'version' => $fontData->version,
                    'category' => $fontData->category,
                    'lastModified' => $fontData->lastModified,
                    'variants' => $fontData->variants,
                    'subsets' => $fontData->subsets,
                ]);

                foreach ($fontData->variants as $variant) {
                    $font->addVariant($variant);
                }
            }
        }

        $this->distantLoaded = true;
    }

    /**
     * Creates the formats the variant lacks, then checks it has them all.
     *
     * @param array<string> $subsets
     * @throws FontException  when it does not
     */
    private function complete(Font $font, FontVariant $variant, array $subsets = []): void
    {
        $variant->convert($font->getId(), $this->formats, $subsets);
        $variant->check($this->formats);
    }

    /**
     * The font of this id, added to the index when it is not there yet.
     *
     * @param array<mixed> $fontData
     */
    private function createFont(array $fontData): Font
    {
        $font = (new Font())->sets([
            'local' => $fontData['local'] ?? false,
            'id' => $fontData['id'] ?? '',
            'family' => $fontData['family'] ?? '',
            'version' => ($fontData['version'] ?? '') ?: 'V1',
            'category' => $fontData['category'] ?? '',
            'lastModified' => $fontData['lastModified'] ?? '',
            'variants' => $fontData['variants'] ?? [],
            'subsets' => $fontData['subsets'] ?? [],
        ]);

        $font->setBasePath($this->fontsPath);

        return $this->fonts[$font->getId()] ??= $font;
    }

    /**
     * The content of a YAML file, empty when there is none.
     *
     * @return array<mixed>
     * @throws \Exception  when it cannot be parsed
     */
    private function getYaml(string $path): array
    {
        if (!\file_exists($path)) {
            return [];
        }

        try {
            return (array) (Yaml::parseFile($path) ?: []);
        } catch (\Throwable $e) {
            throw new \Exception('Unable to parse the YAML file in ' . $path . ' .. ' . $e->getMessage());
        }
    }

    private function dumpYaml(string $path, mixed $data, int $maxLevel = 3): void
    {
        try {
            $fs = new Filesystem();
            $fs->dumpFile($path, Yaml::dump((array) $data, $maxLevel));
            $fs->chmod($path, self::FILE_MODE);
        } catch (\Throwable $e) {
            throw new \Exception('Error dumping the Yml file .. ' . $e->getMessage());
        }
    }

    /**
     * Whether install() may copy a font file from this location: https:// only.
     */
    protected function isAllowedSource(string $file): bool
    {
        return \str_starts_with(\strtolower($file), 'https://');
    }

    /**
     * [family name, font id, weight, style, variant id, subsets] of a query.
     *
     * @param array<string>|null $subsets
     * @return array{string, string, string|null, string|null, string, array<string>}
     */
    private function parseQueryParams(string $family, string|int|null $weight = null, ?string $style = null, ?array $subsets = null): array
    {
        // extract subsets from family
        if (false !== \strpos($family, '@')) {
            $parts = explode('@', $family, 2);
            $family = $parts[0];
            if ('' !== $parts[1]) {
                $subsets = explode(',', $parts[1]);
            }
        }

        // extract variant from family
        if (false !== \strpos($family, '/')) {
            $parts = explode('/', $family, 2);
            $family = $parts[0];
            $weight = $parts[1];
        }

        if (null !== $weight) {
            $weight = (string) $weight;

            if ($weight) {
                if (preg_match("/^(.+)italic$/", $weight, $m)) {
                    $weight = $m[1];
                    $style = 'italic';
                }
            }
        }

        switch ($weight) {
            // the CSS names
            case 'extralight':
                $weight = '200';
                break;
            case 'light':
                $weight = '300';
                break;
            case 'bold':
                $weight = '700';
                break;
            case 'extrabold':
                $weight = '800';
                break;
            case 'regular':
                $weight = '';
                $style = '';
                break;
        }

        return [
            $this->formatFamilyName($family),
            $this->formatFamilyId($family),
            $weight,
            $style,
            $this->formatVariantId((string) $weight, (string) $style),
            $subsets ?? [],
        ];
    }

    private function formatFamilyName(string $id): string
    {
        $name = \str_replace('-', ' ', $id);
        $name = \ucwords($name);
        return $name;
    }

    private function formatFamilyId(string $name): string
    {
        $id = \str_replace(' ', '-', $name);
        $id = \strtolower($id);
        return $id;
    }

    private function formatVariantId(string $weight, string $style): string
    {
        // no weight is the normal one
        if ('' === $weight) {
            $weight = '400';
        }

        if ('italic' === $style) {
            if ('400' === $weight) {
                return 'italic';
            }
            return $weight . 'italic';
        }

        if ('400' === $weight) {
            return 'regular';
        }

        return $weight;
    }
}
