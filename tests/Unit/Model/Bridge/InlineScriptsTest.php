<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Model\Bridge;

use MageBridge\Component\MageBridge\Site\Model\Bridge\Headers;
use MageBridge\Component\MageBridge\Site\Model\Bridge\InlineScripts;
use PHPUnit\Framework\TestCase;

final class InlineScriptsTest extends TestCase
{
    public function testDecodesTheScriptsInTheOrderMagentoSendsThem(): void
    {
        $headers = ['custom' => [
            'child_html' => self::encode("<script>var optionalZipCountries = [\"HK\"];</script>\n"),
            'translate'  => self::encode('<script>var Translator = new Translate([]);</script>'),
        ]];

        $this->assertSame([
            '<script>var optionalZipCountries = ["HK"];</script>',
            '<script>var Translator = new Translate([]);</script>',
        ], InlineScripts::fromHeaders($headers));
    }

    public function testDropsTheMagentoCookieDomain(): void
    {
        $headers = ['custom' => [self::encode("<script>Mage.Cookies.domain = '.store.example.com';</script>")]];

        $this->assertSame(['<script>Mage.Cookies.domain = null;</script>'], InlineScripts::fromHeaders($headers));
    }

    public function testIgnoresMissingAndEmptyEntries(): void
    {
        $this->assertSame([], InlineScripts::fromHeaders([]));
        $this->assertSame([], InlineScripts::fromHeaders(['custom' => ['', false]]));
    }

    public function testAllInTheDisabledMagentoScriptsDisablesEveryScript(): void
    {
        $this->assertTrue(Headers::disablesAllScripts('ALL'));
        $this->assertTrue(Headers::disablesAllScripts('all'));
        $this->assertTrue(Headers::disablesAllScripts('ALL,varien/menu.js'));
        $this->assertTrue(Headers::disablesAllScripts('varien/menu.js, All'));
    }

    public function testIndividualNamesDoNotDisableEveryScript(): void
    {
        $this->assertFalse(Headers::disablesAllScripts(''));
        $this->assertFalse(Headers::disablesAllScripts('varien/menu.js,lib/all.js'));
    }

    public function testHeadersAddThemToTheDocument(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 4) . '/joomla/components/com_magebridge/src/Model/Bridge/Headers.php');

        $this->assertStringContainsString('InlineScripts::fromHeaders($headers)', $source);
    }

    public function testHeadersCheckForAllBeforeAddingAnyScript(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 4) . '/joomla/components/com_magebridge/src/Model/Bridge/Headers.php');

        $this->assertMatchesRegularExpression('/function loadJs\(.*?self::disablesAllScripts\(.*?return false;.*?->addScript\(/s', $source);
    }

    private static function encode(string $value): string
    {
        return strtr(base64_encode($value), '+/=', '-_,');
    }
}
