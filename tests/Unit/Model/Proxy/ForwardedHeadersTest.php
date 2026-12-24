<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Model\Proxy;

use MageBridge\Component\MageBridge\Site\Model\Proxy\ForwardedHeaders;
use PHPUnit\Framework\TestCase;

final class ForwardedHeadersTest extends TestCase
{
    public function testKeepsTheTypeAndDispositionOfTheOutput(): void
    {
        $headers = "HTTP/1.1 200 OK\r\nContent-Type: audio/mpeg\r\nSet-Cookie: a=b\r\n"
            . "content-disposition: attachment; filename=song.mp3\r\nContent-Length: 5\r\n\r\n";

        $this->assertSame(
            ['Content-Type: audio/mpeg', 'content-disposition: attachment; filename=song.mp3'],
            ForwardedHeaders::fromRaw($headers)
        );
        $this->assertSame([], ForwardedHeaders::fromRaw(''));
    }

    public function testProxyUsesIt(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 4) . '/joomla/components/com_magebridge/src/Model/Proxy/Proxy.php');

        $this->assertStringContainsString('ForwardedHeaders::fromRaw(', $source);
    }
}
