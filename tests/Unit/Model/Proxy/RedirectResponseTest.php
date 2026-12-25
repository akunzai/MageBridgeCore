<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Model\Proxy;

use MageBridge\Component\MageBridge\Site\Model\Proxy\RedirectResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RedirectResponseTest extends TestCase
{
    private const MAGENTO = 'https://store.example.com:8443/shop/';
    private const JOOMLA = 'https://www.example.com/store?view=root';

    private static function redirect(string $location, string $extra = ''): RedirectResponse
    {
        $redirect = RedirectResponse::fromHeaders("HTTP/2 302 \r\nlocation: $location\r\n$extra\r\n");
        self::assertNotNull($redirect);

        return $redirect;
    }

    public function testReadsStatusAndLocationOfTheLastBlock(): void
    {
        $redirect = RedirectResponse::fromHeaders(
            "HTTP/1.1 100 Continue\r\n\r\nHTTP/1.1 301 Moved Permanently\r\nLocation: https://example.com/a\r\n\r\n"
        );

        $this->assertNotNull($redirect);
        $this->assertSame(301, $redirect->status);
        $this->assertSame('https://example.com/a', $redirect->location);
        $this->assertSame([], $redirect->messages);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherResponses(): array
    {
        return [
            'nothing'                  => [''],
            'page'                     => ["HTTP/1.1 200 OK\r\n\r\n"],
            'location without redirect' => ["HTTP/1.1 201 Created\r\nLocation: https://example.com/\r\n\r\n"],
            'not modified'             => ["HTTP/1.1 304 Not Modified\r\n\r\n"],
            'no location'              => ["HTTP/1.1 302 Found\r\n\r\n"],
            'empty location'           => ["HTTP/1.1 302 Found\r\nLocation: \r\nX-Other: a\r\n\r\n"],
            'location of an old block' => ["HTTP/1.1 302 Found\r\nLocation: https://example.com/\r\n\r\nHTTP/1.1 200 OK\r\n\r\n"],
        ];
    }

    #[DataProvider('otherResponses')]
    public function testOtherResponsesAreNoRedirect(string $headers): void
    {
        $this->assertNull(RedirectResponse::fromHeaders($headers));
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function locations(): array
    {
        return [
            'page'               => ['https://store.example.com:8443/shop/customer/account/login/', 'customer/account/login/'],
            'other scheme'       => ['http://store.example.com:8443/shop/checkout/cart/', 'checkout/cart/'],
            'index.php'          => ['https://store.example.com:8443/shop/index.php/checkout/cart/', 'checkout/cart/'],
            'bridge script'      => ['https://store.example.com:8443/shop/magebridge.php/checkout/cart/', 'checkout/cart/'],
            'homepage'           => ['https://store.example.com:8443/shop/', ''],
            'homepage, no slash' => ['https://store.example.com:8443/shop', ''],
            'query'              => ['https://store.example.com:8443/shop/a?b=c&d=e', 'a?b=c&d=e'],
            'session ID'         => ['https://store.example.com:8443/shop/a?___SID=U&b=c', 'a?b=c'],
            'two session IDs'    => ['https://store.example.com:8443/shop/a?SID=1&SID=2&b=c', 'a?b=c'],
            'file'               => ['https://store.example.com:8443/shop/media/a.pdf', null],
            'only a session ID'  => ['https://store.example.com:8443/shop/a/?SID=abc123', 'a/'],
            'path'               => ['/shop/checkout/cart/', 'checkout/cart/'],
            'path after Joomla'  => ['https://www.example.com/store?view=root/checkout/cart/', 'checkout/cart/'],
            'Joomla root'        => ['https://www.example.com/store?view=root', ''],
            'storefront page'    => ['https://www.example.com/store?view=root&request=a', null],
            'other Joomla page'  => ['https://www.example.com/contact', null],
            'address as path'    => ['https://store.example.com:8443/shop/http://example.org/', ''],
            'behind index.php'   => ['https://store.example.com:8443/shop/index.php/https://example.org', ''],
            'behind slashes'     => ['https://store.example.com:8443/shop///https://example.org', ''],
            'only slashes'       => ['https://store.example.com:8443/shop///example.org/a', 'example.org/a'],
            'address as query'   => ['/shop/a?b=https://example.org', 'a?b=https://example.org'],
            'path, address'      => ['/shop/http://example.org/', ''],
            'other site'         => ['https://pay.example.org/shop/a', null],
            'look-alike host'    => ['https://store.example.com:8443.example.org/shop/a', null],
            'look-alike path'    => ['https://store.example.com:8443/shopping/a', null],
            'protocol-relative'  => ['//example.org/a', null],
        ];
    }

    #[DataProvider('locations')]
    public function testFindsTheMagentoRequest(string $location, ?string $request): void
    {
        $this->assertSame($request, self::redirect($location)->magentoRequest(self::MAGENTO, self::JOOMLA));
    }

    public function testFindsTheMagentoRequestBehindAPathOfJoomla(): void
    {
        $redirect = self::redirect('https://www.example.com/store/checkout/cart/');

        $this->assertSame('checkout/cart/', $redirect->magentoRequest(self::MAGENTO, 'https://www.example.com/store/'));
        $this->assertNull($redirect->magentoRequest(self::MAGENTO));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function storefrontUrls(): array
    {
        $query = 'https://www.example.com/store?view=root';

        return [
            'page'                => [$query, 'checkout/cart/', $query . '&request=checkout/cart/'],
            'homepage'            => [$query, '', $query],
            'root without query'  => ['https://www.example.com/store/', 'a', 'https://www.example.com/store/?request=a'],
            'root for sh404SEF'   => ['https://www.example.com/index.php?a=b&request=', 'c', 'https://www.example.com/index.php?a=b&request=c'],
            'suffix'              => [$query, 'women/new.html', $query . '&request=women/new.html'],
            'fragment'            => [$query, 'p/#review-form', $query . '&request=p/#review-form'],
            'encoded characters'  => [$query, 'r/?q=C%23&x=1', $query . '&request=r/%3Fq%3DC%2523%26x%3D1'],
            'names Joomla uses'   => [$query, 'r/?option=a&Itemid=7', $query . '&request=r/%3Foption%3Da%26Itemid%3D7'],
        ];
    }

    #[DataProvider('storefrontUrls')]
    public function testBuildsTheStorefrontAddress(string $root, string $request, string $url): void
    {
        $this->assertSame($url, RedirectResponse::storefrontUrl($root, $request));
    }

    /**
     * @return array<string, array{int, string, string, bool}>
     */
    public static function movedBridges(): array
    {
        $http  = 'http://example.com/magebridge.php';
        $https = 'https://example.com/magebridge.php';

        return [
            'to HTTPS'         => [308, $http, $https, true],
            'temporarily'      => [307, $http, $https, true],
            'to www'           => [308, $http, 'https://www.example.com/magebridge.php', true],
            'as GET'           => [301, $http, $https, false],
            'to HTTP'          => [308, $https, $http, false],
            'to another site'  => [308, $http, 'https://example.org/magebridge.php', false],
            'to a page'        => [308, $http, 'https://example.com/checkout/cart/', false],
        ];
    }

    #[DataProvider('movedBridges')]
    public function testRepeatsThePostOnlyForAMovedBridge(int $status, string $from, string $to, bool $repeat): void
    {
        $redirect = RedirectResponse::fromHeaders("HTTP/1.1 $status Moved\r\nLocation: $to\r\n\r\n");

        $this->assertSame($repeat ? $to : null, $redirect?->repeatedBridgeUrl($from));
    }

    public function testOnlyWebUrlsReachTheBrowser(): void
    {
        $this->assertTrue(self::redirect('https://pay.example.org/a')->isWebUrl());
        $this->assertFalse(self::redirect('javascript:alert(1)')->isWebUrl());
        $this->assertFalse(self::redirect('//example.org/a')->isWebUrl());
    }

    public function testRecognisesARedirectOfTheBridgeItself(): void
    {
        $this->assertTrue(self::redirect('https://store.example.com/magebridge.php')->isBridgeEndpoint());
        $this->assertFalse(self::redirect('https://store.example.com/magebridge.php/checkout/cart/')->isBridgeEndpoint());
    }

    public function testReadsTheMessagesForTheVisitor(): void
    {
        $headers = 'x-magebridge-error: ' . base64_encode('Invalid login or password.') . "\r\n"
            . 'X-MageBridge-Notice: ' . base64_encode('Grüße') . "\r\n"
            . "X-MageBridge-Warning: not*base64\r\nX-MageBridge-Error: \r\nX-MageBridge-Customer: a@example.com\r\n"
            . 'X-MageBridge-Warning: ' . base64_encode("\xff\xfe") . "\r\n";

        $this->assertSame([
            ['type' => 'error', 'text' => 'Invalid login or password.'],
            ['type' => 'notice', 'text' => 'Grüße'],
        ], self::redirect('/a', $headers)->messages);
    }
}
