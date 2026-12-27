<?php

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
                $this->$key = $value;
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
     * Check the font variant
     * - has at least a TTF file
     * - create the woff file if missing
     * - create the woff2 file if missing
     * - check if all required formats are present
     */
    public function check(string $fontId, array $formats, array $subsets = []): void
    {
        if (false === $this->hasFile('ttf')) {
            throw new FontException('Missing TTF file');
        }

        $filename = $fontId . '-' . $this->getId();

        // a format counts only once converted (a failed conversion used to be recorded anyway)
        if (false === $this->hasFile('woff') && in_array('woff', $formats)) {
            if ($this->ttf2woff($this->getPath() . '/' . $this->getFile('ttf'), $this->getPath() . '/' . $filename . '.woff', $this->subsetsUnicodes($subsets), 'woff')) {
                $this->addFile('woff', $filename . '.woff');
            }
        }

        if (false === $this->hasFile('woff2') && in_array('woff2', $formats)) {
            if ($this->ttf2woff($this->getPath() . '/' . $this->getFile('ttf'), $this->getPath() . '/' . $filename . '.woff2', $this->subsetsUnicodes($subsets), 'woff2')) {
                $this->addFile('woff2', $filename . '.woff2');
            }
        }

        foreach ($formats as $format) {
            if (empty($this->files[$format])) {
                throw new FontException('Missing ' . $format . ' format file');
            }
        }

        $this->installed = true;
    }

    /** The variant as used by a stylesheet: id, family, style, weight, display, files (paths). */
    public function toFont(): object
    {
        $data = [];
        $data['id'] = $this->id;
        $data['family'] = $this->family;
        $data['style'] = $this->style;
        $data['weight'] = $this->weight;
        $data['display'] = $this->display;
        $data['files'] = [];
        foreach ($this->files as $format => $file) {
            $data['files'][$format] = $this->basePath . '/' . $this->id . '/' . $file;
        }

        return (object) $data;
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

    private function subsetsUnicodes(array $subsets): string
    {
        // ranges joined with ", " (they used to run together, and cyrillic lacked its
        // "U"); no known subset keeps every glyph (an empty --unicodes kept none)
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
     * argument is shell-quoted (a path with a space broke the command) and the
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
