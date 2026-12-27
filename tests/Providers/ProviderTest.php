<?php

namespace JDZ\FontManager\Tests\Providers;

use PHPUnit\Framework\TestCase;
use JDZ\FontManager\Providers\Provider;
use JDZ\FontManager\Tests\Support\Arrays;
use JDZ\FontManager\Tests\Support\FakeProvider;

class ProviderTest extends TestCase
{
    public function testListKeysTheFormattedFontsById(): void
    {
        $provider = new FakeProvider([
            [
                'id' => 'open-sans',
                'family' => 'Open Sans',
                'version' => 'v40',
                'lastModified' => '2024-05-01',
                'category' => 'sans-serif',
                'variants' => ['regular', '700'],
                'subsets' => ['latin'],
                'kind' => 'webfonts#webfont',
            ],
            [
                'id' => 'icons',
                'family' => 'Icons',
                'version' => 'V1',
                'lastModified' => '',
                'category' => '',
                'variants' => [],
                'subsets' => [],
            ],
        ]);

        $this->assertSame(
            [
                'open-sans' => [
                    'id' => 'open-sans',
                    'family' => 'Open Sans',
                    'version' => 'v40',
                    'lastModified' => '2024-05-01',
                    'category' => 'sans-serif',
                    'variants' => ['regular', '700'],
                    'subsets' => ['latin'],
                ],
                'icons' => ['id' => 'icons', 'family' => 'Icons', 'version' => 'V1', 'lastModified' => '', 'category' => ''],
            ],
            Arrays::export($provider->list()),
        );
    }

    public function testInfosReturnsFalseWhenFetchFails(): void
    {
        $provider = $this->getMockBuilder(Provider::class)
            ->onlyMethods(['fetchList', 'fetchInfos'])
            ->getMock();

        $provider->expects($this->once())
            ->method('fetchInfos')
            ->with('test-id', 'Test Family')
            ->willReturn(false);

        $result = $provider->infos('test-id', 'Test Family');

        $this->assertFalse($result);
    }

    public function testInfosReturnsObjectWhenFetchSucceeds(): void
    {
        $mockData = (object) [
            'id' => 'test-font',
            'family' => 'Test Font',
            'version' => 'v1.0',
            'lastModified' => '2026-01-01',
            'category' => 'sans-serif',
            'variants' => ['regular'],
            'subsets' => ['latin'],
        ];

        $provider = $this->getMockBuilder(Provider::class)
            ->onlyMethods(['fetchList', 'fetchInfos'])
            ->getMock();

        $provider->expects($this->once())
            ->method('fetchInfos')
            ->with('test-font', 'Test Font')
            ->willReturn($mockData);

        $result = $provider->infos('test-font', 'Test Font');

        $this->assertSame(
            [
                'id' => 'test-font',
                'family' => 'Test Font',
                'version' => 'v1.0',
                'lastModified' => '2026-01-01',
                'category' => 'sans-serif',
                'variants' => ['regular'],
                'subsets' => ['latin'],
            ],
            get_object_vars($result),
        );
    }
    /**
     * Every request has a 5 s connect and a 30 s total timeout (an unreachable provider
     * hung the installer), verifies the certificate and follows redirects.
     */
    public function testRequestsHaveTimeouts(): void
    {
        $provider = new class extends \JDZ\FontManager\Providers\MrandtlfProvider {
            public function options(string $url, ?string $referer = null): array
            {
                return $this->curlOptions($url, $referer);
            }
        };

        $options = $provider->options('https://example.com/fonts');

        $this->assertSame(5, $options[\CURLOPT_CONNECTTIMEOUT] ?? null);
        $this->assertSame(30, $options[\CURLOPT_TIMEOUT] ?? null);
        $this->assertSame(true, $options[\CURLOPT_SSL_VERIFYPEER] ?? null);
        $this->assertSame('https://example.com/fonts', $options[\CURLOPT_URL] ?? null);
        $this->assertArrayNotHasKey(\CURLOPT_REFERER, $options);
    }

    /**
     * The API key is URL-encoded in the query, and the Referer sent to Google is the
     * API URL without it (the key travelled in the Referer header too).
     */
    public function testTheGoogleKeyIsEncodedAndNotSentAsReferer(): void
    {
        $provider = new class ('a b&c=d') extends \JDZ\FontManager\Providers\GooglefontsProvider {
            public function url(): string
            {
                return $this->providerUrl;
            }

            public function referer(): ?string
            {
                return $this->refererUrl();
            }
        };

        $this->assertSame(\JDZ\FontManager\Providers\GooglefontsProvider::GFONTS_PROVIDER_URL . '?key=a%20b%26c%3Dd', $provider->url());
        $this->assertSame(\JDZ\FontManager\Providers\GooglefontsProvider::GFONTS_PROVIDER_URL, $provider->referer());
    }

    /**
     * getFont() stored a font only when its id was already known, then read an undefined
     * key (a TypeError for a new id). Deprecated: nothing calls it.
     */
    public function testGetFontKeepsTheFirstFontOfAnId(): void
    {
        $provider = new class extends Provider {
            protected function fetchList(): array
            {
                return [];
            }

            protected function fetchInfos(string $id, string $family): object|false
            {
                return false;
            }

            public function font(array $data): object
            {
                return $this->getFont($data);
            }
        };

        $first = $provider->font(['id' => 'lobster-test', 'family' => 'Lobster']);
        $again = $provider->font(['id' => 'lobster-test', 'family' => 'Other']);

        $this->assertSame('Lobster', $first->family);
        $this->assertSame($first, $again);
    }
}
