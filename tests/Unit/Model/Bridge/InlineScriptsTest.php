<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Model\Bridge;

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

    public function testFollowsTheSettingThatDisablesMagentoScripts(): void
    {
        $headers = ['custom' => [self::encode('<script>new Translate([]);</script>')]];

        $this->assertSame([], InlineScripts::fromHeaders($headers, 1));
        $this->assertSame([], InlineScripts::fromHeaders($headers, 2));
        $this->assertCount(1, InlineScripts::fromHeaders($headers, 3));
    }

    public function testHeadersAddThemToTheDocument(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 4) . '/joomla/components/com_magebridge/src/Model/Bridge/Headers.php');

        $this->assertStringContainsString('InlineScripts::fromHeaders($headers, $disableJsAll)', $source);
    }

    private static function encode(string $value): string
    {
        return strtr(base64_encode($value), '+/=', '-_,');
    }
}
