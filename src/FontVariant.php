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
use Symfony\Component\Filesystem\Filesystem;

/**
 * One weight / style of a font and its files, one per format.
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class FontVariant implements \JsonSerializable
{
    private string $id = '';
    private string $family = '';
    private string $style = 'normal';
    private string $weight = '';
    private string $display = '';

    private bool $installed = false;
    private string $basePath = '';

    /** @var array<string, string> the file names, keyed by format */
    private array $files = [];

    /**
     * The non-empty properties.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): mixed
    {
        $data = [];
        $data['id'] = $this->id;
        $data['family'] = $this->family;

        if ('' !== $this->style) {
            $data['style'] = $this->style;
        }

        if ($this->weight) {
            $data['weight'] = $this->weight;
        }

        if ('' !== $this->display) {
            $data['display'] = $this->display;
        }

        if (true === $this->installed) {
            $data['installed'] = $this->installed;
        }

        if ($this->files) {
            $data['files'] = $this->files;
        }

        return $data;
    }

    /** The folder of its font. */
    public function setBasePath(string $path): self
    {
        $this->basePath = $path;
        return $this;
    }

    /** Whether every format asked for is on disk; sets it when given. */
    public function isInstalled(?bool $installed = null): bool
    {
        if (null !== $installed) {
            $this->installed = $installed;
        }
        return $this->installed;
    }

    /** The folder of the variant (font folder / id). */
    public function getPath(): string
    {
        return $this->basePath . '/' . $this->id;
    }

    /**
     * The file names, keyed by format.
     *
     * @return array<string, string>
     */
    public function getFiles(): array
    {
        return $this->files;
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
                // an unquoted YAML value (`version: 2`) is read as its text, as a file saved by
                // save() holds it
                $this->$key = match (true) {
                    is_string($this->$key) && is_scalar($value) => (string) $value,
                    is_bool($this->$key) && is_scalar($value) => (bool) $value,
                    default => $value,
                };
            }
        }
        return $this;
    }

    /** The variant id (`regular`, `700italic`, …). */
    public function getId(): string
    {
        return $this->id;
    }

    /** The file name of a format (it must exist, see hasFile()). */
    public function getFile(string $ext): string
    {
        return $this->files[$ext];
    }

    /** Whether the variant has a file of this format. */
    public function hasFile(string $ext): bool
    {
        return isset($this->files[$ext]);
    }

    /** Records the file name of a format. */
    public function addFile(string $ext, string $filename): self
    {
        $this->files[$ext] = $filename;
        return $this;
    }

    /**
     * Creates the woff and woff2 files that $formats asks for and the variant does not have,
     * from its ttf (without one, nothing). A conversion that fails leaves the format missing:
     * check() says so.
     *
     * @param array<string> $formats
     * @param array<string> $subsets  The glyphs to keep; none keeps them all
     */
    public function convert(string $fontId, array $formats, array $subsets = []): void
    {
        if (!$this->hasFile('ttf')) {
            return;
        }

        $filename = $fontId . '-' . $this->getId();

        foreach (['woff', 'woff2'] as $format) {
            if ($this->hasFile($format) || !in_array($format, $formats, true)) {
                continue;
            }

            $converted = $this->ttf2woff(
                $this->getPath() . '/' . $this->getFile('ttf'),
                $this->getPath() . '/' . $filename . '.' . $format,
                $this->subsetsUnicodes($subsets),
                $format,
            );

            if ($converted) {
                $this->addFile($format, $filename . '.' . $format);
            }
        }
    }

    /**
     * Whether the variant has its ttf and every format asked for (it is then installed). It
     * only looks: convert() creates the missing files.
     *
     * @param array<string> $formats
     * @throws FontException  for the first file it does not have
     */
    public function check(array $formats): void
    {
        if (!$this->hasFile('ttf')) {
            throw new FontException('Missing TTF file');
        }

        foreach ($formats as $format) {
            if (empty($this->files[$format])) {
                throw new FontException('Missing ' . $format . ' format file');
            }
        }

        $this->installed = true;
    }

    /** The variant as used by a stylesheet, under its own id (Font::toFont() gives the font's). */
    public function toFont(): FontFace
    {
        return new FontFace(
            id: $this->id,
            family: $this->family,
            style: $this->style,
            weight: $this->weight,
            display: $this->display,
            files: array_map(fn(string $file): string => $this->getPath() . '/' . $file, $this->files),
        );
    }

    /**
     * The content of the variant's font.yml.
     *
     * @return array<string, mixed>
     */
    public function toFile(): array
    {
        $data = [];
        $data['id'] = $this->id;
        $data['family'] = $this->family;
        if ($this->style) {
            $data['style'] = $this->style;
        }
        if ($this->weight) {
            $data['weight'] = $this->weight;
        }
        if ($this->display) {
            $data['display'] = $this->display;
        }
        return $data;
    }

    /**
     * The --unicodes value of the subsets; no known subset keeps every glyph.
     *
     * @param array<string> $subsets
     */
    private function subsetsUnicodes(array $subsets): string
    {
        $ranges = [];
        foreach ($subsets as $subset) {
            switch ($subset) {
                case 'cyrillic-ext':
                    $ranges[] = "U+0460-052F, U+1C80-1C88, U+20B4, U+2DE0-2DFF, U+A640-A69F, U+FE2E-FE2F";
                    break;
                case 'cyrillic':
                    $ranges[] = "U+0400-045F, U+0490-0491, U+04B0-04B1, U+2116";
                    break;
                case 'greek-ext':
                    $ranges[] = "U+1F00-1FFF";
                    break;
                case 'greek':
                    $ranges[] = "U+0370-03FF";
                    break;
                case 'latin-ext':
                    $ranges[] = "U+0100-024F, U+0259, U+1E00-1EFF, U+2020, U+20A0-20AB, U+20AD-20CF, U+2113, U+2C60-2C7F, U+A720-A7FF";
                    break;
                case 'latin':
                    $ranges[] = "U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+2000-206F, U+2074, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD";
                    break;
            }
        }

        return $ranges ? implode(', ', $ranges) : '*';
    }

    /**
     * The pyftsubset conversion (protected so a test can stand in for it). Every
     * argument is shell-quoted (a path may hold a space) and the
     * tool's stderr is captured with its output instead of reaching the console.
     */
    protected function ttf2woff(string $ttfPath, string $targetPath, string $range, string $flavor): bool
    {
        $cmd = [
            'pyftsubset',
            $ttfPath,
            '--output-file=' . $targetPath,
            '--flavor=' . $flavor,
            '--layout-features=*',
            '--with-zopfli',
            '--unicodes=' . $range,
        ];

        $output = null;
        $code = null;
        \exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $output, $code);

        if (0 === $code && \file_exists($targetPath)) {
            $fs = new Filesystem();
            $fs->chmod($targetPath, FontsDb::FILE_MODE);
            return true;
        }

        return false;
    }
}
