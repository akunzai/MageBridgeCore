<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Model\Proxy;

use MageBridge\Component\MageBridge\Site\Model\Proxy\RawOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RawOutputTest extends TestCase
{
    private const OK = "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n";

    public function testReadsTheStatusOfTheLastBlock(): void
    {
        $this->assertSame(200, RawOutput::status("HTTP/1.1 100 Continue\r\n\r\n" . self::OK));
        $this->assertSame(0, RawOutput::status(''));
    }

    /**
     * @return array<string, array{bool, string, string, bool}>
     */
    public static function outputs(): array
    {
        return [
            'AJAX answer'          => [true, self::OK, '[]', true],
            'not the storefront'   => [false, self::OK, '[]', false],
            'empty'                => [true, self::OK, '', false],
            'error status'         => [true, "HTTP/1.1 500 Internal Server Error\r\n\r\n", 'oops', false],
            'bridge data'          => [true, self::OK, '{"meta":{"type":"meta"}}', false],
            'bridge data, not first' => [true, self::OK, 'Notice: x{"block":{},"meta" : {"data":{}}}', false],
            'customer data'        => [true, self::OK, '{"magento_customer":{"name":"x"}}', false],
            'bridge content type'  => [true, "HTTP/1.1 200 OK\r\nContent-Type: application/magebridge\r\n\r\n", '[]', false],
        ];
    }

    #[DataProvider('outputs')]
    public function testDecidesWhatReachesTheBrowser(bool $isSite, string $headers, string $output, bool $expected): void
    {
        $this->assertSame($expected, RawOutput::isForBrowser($isSite, $headers, $output));
    }

    public function testAFailingBridgeAnswersWithAnErrorStatus(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 4) . '/magento/magebridge.php');

        $this->assertMatchesRegularExpression('/catch \(Throwable \$e\) \{.*?http_response_code\(500\);.*?throw \$e;/s', $source);
    }

    public function testProxySendsTheUndecodedOutput(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 4) . '/joomla/components/com_magebridge/src/Model/Proxy/Proxy.php');

        $this->assertStringNotContainsString('sendDirectOutputUrlResponse($response);', $source);
        $this->assertStringContainsString('RawOutput::isForBrowser(', $source);
    }
}
