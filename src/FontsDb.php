<?php

/**
 * (c) Joffrey Demetz <joffrey.demetz@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JDZ\FontManager;

use JDZ\FontManager\Font;
use JDZ\FontManager\FontVariant;
use JDZ\FontManager\Exceptions\FontException;
use JDZ\FontManager\Exceptions\FontNotAvailableException;
use JDZ\FontManager\Exceptions\VariantNotAvailableException;
use JDZ\FontManager\Providers\Provider;
use Symfony\Component\Yaml\Yaml;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A local web-font folder indexed in YAML (fonts.yml, one font.yml per font and per
 * variant), filled from remote providers.
 *
 * The queries that look at installed files (isInstalled(), has(), get(), check()) and
 * load() create a missing woff / woff2 with pyftsubset when a variant has its ttf.
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class FontsDb
{
    /** The mode of the font files and indexes written: readable data, not executables (was 0755). */
    public const FILE_MODE = 0644;

    private string $fontsPath;
    private array $formats;
    private array $providers = [];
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
     * Saves the index, once it was loaded: an index never loaded (or whose load
     * failed) used to be rewritten as an empty list. A failed save is a warning: an
     * exception thrown out of a destructor is a fatal error at shutdown.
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
    public function addProvider(Provider $provider): self
    {
        $this->providers[] = $provider;
        return $this;
    }

    /**
     * Reads the index and the font folders (creating missing woff / woff2, see the class
     * doc); with $prefetch, also the providers' catalogs, then saves.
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
     * A missing woff / woff2 is created on the way (pyftsubset).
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
            $this->fonts[$id]->getFontVariant($variantId)
              ->check($family, $this->formats, $subsets);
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
     * Check if requested font variant is available and installed (a missing woff / woff2
     * is created on the way)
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
        // @throws FontExcepton when a required file is missing
        $this->fonts[$id]->getFontVariant($variantId)
          ->check($family, $this->formats, $subsets);
    }

    /**
     * Install a font
     * - check if the font is already installed
     * - ignore local fonts
     * - fetch font infos from providers
     * - check if the variant is available
     * - copy the font files
     * - check evrything is ok
     * - save the YML files
     * A provider file location that is not https:// is refused before anything is copied.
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

        // unknown locally: ask the providers once before giving up (a caller that
        // never ran loadDistantFonts() used to hit an undefined key here)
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

        // a subset the font does not have (install() used to return quietly)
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

        if (!in_array($variantId, $infos->variants)) {
            throw (new VariantNotAvailableException())
              ->setFontData($family, $weight, $style, $variantId, $subsets)
              ->setAvailableVariants($this->fonts[$id]->getAvailableVariants());
        }

        $variantData = $infos->fontVariants[$variantId];

        if ('' === $variantData->id) {
            $variantData->id = $this->formatVariantId($variantData->weight, $variantData->style);

            if ('' === $variantData->id) {
                $variantData->id = $this->formatFamilyId($variantData->family);
            }
        }

        if (true === $font->hasFontVariant($variantData->id)) {
            $fontVariant = $font->getFontVariant($variantData->id);

            try {

                $fontVariant->check($font->getId(), $this->formats, $subsets);
                // already has all the needed the files
                return;
            } catch (\Throwable $e) {
                // missing files
            }
        } else {
            $variantData->family = $variantData->family ?? $font->getFamily();
            $fontVariant = $this->createFontVariant($variantData);
        }

        $basePath = $this->fontsPath . '/' . $font->getId() . '/' . $fontVariant->getId() . '/';

        // https:// only, checked before anything is copied: a spoofed provider answer naming
        // a local path or file:// would copy a local file into the fonts folder
        foreach ($variantData->files as $ext => $distFile) {
            if (in_array($ext, $this->formats) && false === $fontVariant->hasFile($ext) && false === $this->isAllowedSource((string) $distFile)) {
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

            $basePath = $this->fontsPath . '/' . $font->getId() . '/' . $fontVariant->getId() . '/';
            $filename = $font->getId() . '-' . $fontVariant->getId();

            $fs = new Filesystem();
            $fs->copy($distFile, $basePath . $filename . '.' . $ext);
            $fs->chmod($basePath . $filename . '.' . $ext, self::FILE_MODE);
            $fontVariant->addFile($ext, $filename . '.' . $ext);
        }

        $fontVariant->check($font->getId(), $this->formats, $subsets);

        $font->addFontVariant($fontVariant);
        $fontVariant->isInstalled(true);
        $font->isInstalled(true);

        $this->save();
    }

    /**
     * Get a FontVariant object
     * - font variant properties
     * - font variant format files paths
     * False when it is not installed (see has()).
     */
    public function get(string $family, string|int|null $weight = null, ?string $style = null, ?array $subsets = null): object|false
    {
        if (false === $this->has($family, $weight, $style, $subsets)) {
            return false;
        }

        list($family, $id, $weight, $style, $variantId, $subsets) = $this->parseQueryParams($family, $weight, $style, $subsets);

        return $this->fonts[$id]->toFont($variantId);
    }

    /**
     * Whether the font variant is installed (isInstalled(), so a missing woff / woff2 is
     * created on the way).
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
        $fonts = (array) $this->getYaml($this->fontsPath . '/fonts.yml');

        foreach ($fonts as $font) {
            $this->createFont((object) $font);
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

            $fontData = (object) $fontData;

            $font = $this->createFont($fontData);

            foreach (new \DirectoryIterator($folderFI->getPathname() . '/') as $fontFI) {
                if (true === $fontFI->isDot() || false === $fontFI->isDir()) {
                    continue;
                }

                $variantData = $this->getYaml($fontFI->getPathname() . '/font.yml');

                if (empty($variantData)) {
                    continue;
                }

                $variantData = (object) $variantData;
                $variantData->weight = $variantData->weight ?? '';
                $variantData->style = $variantData->style ?? '';
                $variantData->family = $variantData->family ?? $font->getFamily();
                unset($variantData->filename);

                $variantData->id = (string) ($variantData->id ?? '');
                $variantData->weight = (string) $variantData->weight;
                $variantData->style = (string) $variantData->style;

                if ('' === $variantData->id) {
                    $variantData->id = $this->formatVariantId($variantData->weight, $variantData->style);

                    if ('' === $variantData->id) {
                        $variantData->id = $this->formatFamilyId($variantData->family);
                    }
                }

                $variant = $this->createFontVariant($variantData);

                foreach (new \DirectoryIterator($fontFI->getPathname() . '/') as $variantFI) {
                    if (true === $variantFI->isDot() || true === $variantFI->isDir() || 'font.yml' === $variantFI->getFilename()) {
                        continue;
                    }
                    $variant->addFile($variantFI->getExtension(), $variantFI->getFilename());
                }

                $font->addFontVariant($variant);

                try {
                    $variant->check($font->getId(), $this->formats);
                    $font->isInstalled(true);
                } catch (\Throwable $e) {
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
            $fonts = $provider->list();

            foreach ($fonts as $fontData) {
                if (!isset($this->fonts[$fontData->id])) {
                    $font = $this->createFont($fontData);
                    $this->fonts[$font->getId()] = $font;
                } else {
                    $font = $this->fonts[$fontData->id];
                }
                foreach ($fontData->variants as $variant) {
                    $font->addVariant($variant);
                }
            }
        }

        $this->distantLoaded = true;
    }

    private function createFont(object $fontData): Font
    {
        if (isset($this->fonts[$fontData->id])) {
            return $this->fonts[$fontData->id];
        }

        if (empty($fontData->version)) {
            $fontData->version = 'V1';
        }

        $font = new Font();

        $font->sets([
            'local' => $fontData->local ?? false,
            'id' => $fontData->id,
            'family' => $fontData->family,
            'version' => $fontData->version,
            'category' => $fontData->category ?? '',
            'lastModified' => $fontData->lastModified ?? '',
            'variants' =>  $fontData->variants ?? [],
            'subsets' => $fontData->subsets ?? [],
        ]);

        $font->setBasePath($this->fontsPath);
        $font->checkId();

        if (isset($this->fonts[$font->getId()])) {
            return $this->fonts[$font->getId()];
        }

        $this->fonts[$font->getId()] = $font;

        return $font;
    }

    private function createFontVariant(object $variantData): FontVariant
    {
        $variant = new FontVariant();

        $variant->sets([
            'id' => $variantData->id,
            'family' => $variantData->family,
            'style' => $variantData->style ?? 'normal',
            'weight' => $variantData->weight ?? '',
            'display' => $variantData->display ?? '',
        ]);

        return $variant;
    }

    private function getYaml(string $path): array
    {
        $data = [];

        if (\file_exists($path)) {
            try {
                $data = Yaml::parseFile($path);
                if (empty($data)) {
                    $data = [];
                }
            } catch (\Throwable $e) {
                throw new \Exception('Unable to parse the YAML file in ' . $path . ' .. ' . $e->getMessage());
            }
        }

        return $data;
    }

    private function dumpYaml(string $path, mixed $data, int $maxLevel = 3): void
    {
        try {
            $fs = new Filesystem();
            // the inline level goes to Yaml::dump() (it went to dumpFile(), which ignored it)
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
            // the CSS names: extra-light is 200, extra-bold 800 (they read as 100 / 900)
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
        // no weight is the normal one ('' with a style 'normal' used to give '')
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
