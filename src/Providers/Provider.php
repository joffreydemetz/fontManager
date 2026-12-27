<?php

declare(strict_types=1);

/**
 * (c) Joffrey Demetz <joffrey.demetz@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JDZ\FontManager\Providers;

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
     * The provider's catalog, keyed by font id.
     *
     * @return array<string, ProviderFont>
     * @throws \Exception  when the catalog cannot be fetched or read
     */
    public function list(): array
    {
        $fonts = [];
        foreach ($this->fetchList() as $item) {
            $font = $this->formatFont($item);
            $fonts[$font->id] = $font;
        }

        return $fonts;
    }

    /**
     * One font with its variants and their remote files (`fontVariants`), false when the
     * provider does not have it or answers nothing usable.
     */
    public function infos(string $id, string $family): ProviderFont|false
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
     * The font of a raw entry (its `fontVariants` raw too, or already ProviderVariant).
     */
    protected function formatFont(object $data): ProviderFont
    {
        if ($data instanceof ProviderFont) {
            return $data;
        }

        return new ProviderFont(
            id: self::text($data->id ?? null),
            family: self::text($data->family ?? null),
            version: self::text($data->version ?? null),
            lastModified: self::text($data->lastModified ?? null),
            category: self::text($data->category ?? null),
            variants: array_map(self::text(...), (array) ($data->variants ?? [])),
            subsets: array_map(self::text(...), (array) ($data->subsets ?? [])),
            fontVariants: array_map($this->formatFontVariant(...), (array) ($data->fontVariants ?? [])),
        );
    }

    /**
     * The variant of a raw entry: `id`, and `style`, `weight`, `display`, `files` when it has
     * them.
     */
    protected function formatFontVariant(object $data): ProviderVariant
    {
        if ($data instanceof ProviderVariant) {
            return $data;
        }

        return new ProviderVariant(
            id: self::text($data->id ?? null),
            style: self::text($data->style ?? 'normal'),
            weight: self::text($data->weight ?? null),
            display: self::text($data->display ?? 'swap'),
            files: array_map(self::text(...), (array) ($data->files ?? [])),
        );
    }

    /** A value of a provider's JSON as text, '' for anything but a scalar. */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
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
            $weight = $m[1];
            $style = 'italic';
        } else {
            $weight = $variant;
            $style = 'normal';
        }

        return [$weight, $style, $variant];
    }
}
