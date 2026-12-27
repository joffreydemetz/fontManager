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
 * The google-webfonts-helper API (gwfh.mranftl.com): no key, every format.
 *
 * @author  Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class MrandtlfProvider extends Provider
{
    public const MRANDFTL_PROVIDER_URL = 'https://gwfh.mranftl.com/api/fonts';

    protected string $providerUrl = self::MRANDFTL_PROVIDER_URL;

    /**
     * The catalog.
     *
     * @return array<object>
     * @throws \Exception  when the API answers nothing, or anything but a list (an
     *                     unreadable answer used to give an empty catalog without a word)
     */
    protected function fetchList(): array
    {
        $result = $this->fetch($this->providerUrl, $this->providerUrl);

        if (false === $result) {
            throw new \Exception('Error updating font list from ' . $this->providerUrl);
        }

        $response = \json_decode($result);

        if (!\is_array($response)) {
            throw new \Exception('Error updating font list from ' . $this->providerUrl);
        }

        return $response;
    }

    /**
     * One font with the files of every format per variant. The request has the same
     * options as the catalog's (it had no timeout), the id URL-encoded.
     */
    protected function fetchInfos(string $id, string $family): object|false
    {
        $result = $this->fetch($this->providerUrl . '/' . \rawurlencode($id));

        if (false === $result) {
            return false;
        }

        $infos = \json_decode($result);

        // anything but a JSON object is no font (the cast object was never empty)
        if (!\is_object($infos)) {
            return false;
        }

        if (empty($infos->variants)) {
            return false;
        }

        $variants = [];
        $fontVariants = [];
        foreach ($infos->variants as $variantInfos) {
            list($weight, $style, $variantId) = $this->formatVariantParams((string) $variantInfos->id);

            $variants[] = $variantId;

            $fontVariants[$variantId] = $this->formatFontVariant((object) [
                'id' => $variantId,
                'family' => $family,
                'weight' => $weight,
                'style' => $style,
            ]);

            foreach (['ttf', 'woff', 'woff2', 'eot', 'svg'] as $format) {
                if (empty($variantInfos->$format)) {
                    continue;
                }

                $fontVariants[$variantId]->files[$format] = $variantInfos->$format;
            }
        }

        $infos->variants = $variants;

        $font = $this->formatFont($infos);
        $font->fontVariants = $fontVariants;

        return $font;
    }
}
