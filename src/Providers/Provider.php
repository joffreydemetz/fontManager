<?php

/**
 * (c) Joffrey Demetz <joffrey.demetz@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JDZ\FontManager\Providers;

use JDZ\FontManager\Providers\ProviderInterface;

/**
 * A remote font catalog: list() the fonts it has, infos() the files of one of them.
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
abstract class Provider implements ProviderInterface
{
    /** Seconds allowed to connect to the provider (an unreachable one hung the installer). */
    public const CONNECT_TIMEOUT = 5;

    /** Seconds allowed for a whole request. */
    public const TIMEOUT = 30;

    protected string $providerUrl;

    /**
     * The provider's catalog, keyed by font id: id, family, version, lastModified,
     * category, variants, subsets.
     *
     * @return array<string, object>
     * @throws \Exception  when the catalog cannot be fetched or read
     */
    public function list(): array
    {
        $fonts = [];
        foreach ($this->fetchList() as $item) {
            $fonts[$item->id] = $this->formatFont($item);
        }

        return $fonts;
    }

    /**
     * One font with its variants and their remote files (`fontVariants`), false when the
     * provider does not have it or answers nothing usable.
     */
    public function infos(string $id, string $family): object|false
    {
        if (false === ($data = $this->fetchInfos($id, $family))) {
            return false;
        }

        return $this->formatFont($data);
    }

    /**
     * The raw catalog entries, each with an `id`.
     *
     * @return array<object>
     */
    abstract protected function fetchList(): array;

    /**
     * The raw entry of one font, with its `fontVariants`, or false.
     */
    abstract protected function fetchInfos(string $id, string $family): object|false;

    /**
     * The curl options of a request: certificate verified, redirects followed, the
     * timeouts, and the Referer when one is given.
     *
     * @return array<int, mixed>
     */
    protected function curlOptions(string $url, ?string $referer = null): array
    {
        $options = [
            \CURLOPT_URL => $url,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_HEADER => false,
            \CURLOPT_FOLLOWLOCATION => true,
            \CURLOPT_SSL_VERIFYPEER => true,
            \CURLOPT_CONNECTTIMEOUT => static::CONNECT_TIMEOUT,
            \CURLOPT_TIMEOUT => static::TIMEOUT,
        ];

        if (null !== $referer) {
            $options[\CURLOPT_REFERER] = $referer;
        }

        return $options;
    }

    /**
     * The body of a GET request, or false when it failed or came back empty.
     */
    protected function fetch(string $url, ?string $referer = null): string|false
    {
        $ch = \curl_init();
        \curl_setopt_array($ch, $this->curlOptions($url, $referer));
        $result = \curl_exec($ch);

        return \is_string($result) && '' !== $result ? $result : false;
    }

    /**
     * The font stored under the id of $fontData, storing it the first time (it stored a
     * font only when its id was already known, then read an undefined key).
     *
     * @param array<string, mixed> $fontData
     * @deprecated since 2.2.0, removed in 3.0.0: nothing calls it
     */
    protected function getFont(array $fontData): object
    {
        static $fonts = [];

        $fontData = (object) $fontData;

        if (!isset($fonts[$fontData->id])) {
            $fonts[$fontData->id] = $fontData;
        }

        return $fonts[$fontData->id];
    }

    /**
     * The provider-neutral font object: id, family, version, lastModified, category, and
     * variants, subsets, fontVariants when present.
     */
    protected function formatFont(object $data): object
    {
        $font = new \stdClass();
        $font->id = $data->id;
        $font->family = $data->family;
        $font->version = $data->version;
        $font->lastModified = $data->lastModified;
        $font->category = $data->category;

        if (!empty($data->variants)) {
            $font->variants = $data->variants;
        }

        if (!empty($data->subsets)) {
            $font->subsets = $data->subsets;
        }

        if (!empty($data->fontVariants)) {
            $font->fontVariants = $data->fontVariants;
        }

        return $font;
    }

    /**
     * The provider-neutral variant object: id, style, weight, display, files (empty).
     */
    protected function formatFontVariant(object $data): object
    {
        $fontVariant = new \stdClass();
        $fontVariant->id = $data->id;
        $fontVariant->style = $data->style ?? 'normal';
        $fontVariant->weight = $data->weight ?? '';
        $fontVariant->display = $data->display ?? 'swap';
        $fontVariant->files = [];
        return $fontVariant;
    }

    /**
     * [weight, style, id] of a provider variant name (`regular`, `italic`, `700`,
     * `700italic`).
     *
     * @return array{string, string, string}
     */
    protected function formatVariantParams(string $variant): array
    {
        if (empty($variant) || 'regular' === $variant) {
            $variant = 'regular';
            $weight = '400';
            $style = 'normal';
        } elseif ('italic' === $variant) {
            $weight = '400';
            $style = 'italic';
        } elseif (preg_match("/^(\d{3})italic$/", $variant, $m)) {
            $weight = (string) $m[1];
            $style = 'italic';
        } else {
            $weight = $variant;
            $style = 'normal';
        }

        return [$weight, $style, $variant];
    }
}
