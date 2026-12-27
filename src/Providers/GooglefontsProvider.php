<?php

/**
 * (c) Joffrey Demetz <joffrey.demetz@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JDZ\FontManager\Providers;

use JDZ\FontManager\Providers\Provider;

/**
 * The Google Fonts Developer API (needs an API key).
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class GooglefontsProvider extends Provider
{
    public const GFONTS_PROVIDER_URL = 'https://www.googleapis.com/webfonts/v1/webfonts';

    protected string $providerUrl = self::GFONTS_PROVIDER_URL;

    /**
     * @param string|null $googleFontsApiKey  The API key; null reads GOOGLE_FONTS_API_KEY from $_ENV
     */
    public function __construct(?string $googleFontsApiKey = null)
    {
        if (null === $googleFontsApiKey) {
            $googleFontsApiKey = $_ENV['GOOGLE_FONTS_API_KEY'] ?? '';
        }
        // URL-encoded (it was concatenated as is)
        $this->providerUrl .= '?key=' . \rawurlencode($googleFontsApiKey);
    }

    /**
     * The catalog, without the files (infos() fetches them per font).
     *
     * @return array<object>
     * @throws \Exception  when the API answers nothing or an error body (an invalid key)
     */
    protected function fetchList(): array
    {
        $result = $this->fetch($this->providerUrl, $this->refererUrl());

        if (false === $result) {
            throw new \Exception('Error updating font list from ' . $this->maskedUrl());
        }

        // an API error body (an invalid key) has no items: it used to be a warning and an empty catalog
        $response = \json_decode($result);
        if (!isset($response->items)) {
            throw new \Exception('Error updating font list from ' . $this->maskedUrl());
        }
        $items = (array) $response->items;

        foreach ($items as $item) {
            $item->id = $this->formatFontId($item);
            unset($item->files);
        }

        return $items;
    }

    /**
     * One family with its ttf file per variant.
     */
    protected function fetchInfos(string $id, string $family): object|false
    {
        $result = $this->fetch($this->providerUrl . '&family=' . \urlencode($family));

        if (false === $result) {
            return false;
        }

        $infos = \json_decode($result);

        if (\is_string($infos)) {
            return false;
        }

        if (empty($infos)) {
            return false;
        }

        $infos = (object) $infos;

        if (empty($infos->items[0])) {
            return false;
        }

        $infos = (object) $infos->items[0];

        if (empty($infos->files)) {
            return false;
        }

        $infos->id = $this->formatFontId($infos);
        $infos->files = (array) $infos->files;

        $variants = [];
        $fontVariants = [];

        foreach ($infos->files as $variantId => $filename) {
            list($weight, $style, $variantId) = $this->formatVariantParams((string) $variantId);

            $variants[] = $variantId;

            $fontVariants[$variantId] = $this->formatFontVariant((object) [
                'id' => $variantId,
                'family' => $family,
                'weight' => $weight,
                'style' => $style,
            ]);

            $fontVariants[$variantId]->files['ttf'] = $filename;
        }

        $infos->variants = $variants;
        $font = $this->formatFont($infos);
        $font->fontVariants = $fontVariants;
        return $font;
    }

    /**
     * The Referer of the catalog request: the API URL without its query (the API key
     * travelled in the header too).
     */
    protected function refererUrl(): string
    {
        return \explode('?', $this->providerUrl, 2)[0];
    }

    /** the provider URL for a message: the API key masked (it used to be printed) */
    private function maskedUrl(): string
    {
        return (string) preg_replace('/([?&]key=)[^&]*/', '$1***', $this->providerUrl);
    }

    private function formatFontId(object $data): string
    {
        $id = strtolower($data->family);
        $id = str_replace(' ', '-', $id);
        return $id;
    }
}
