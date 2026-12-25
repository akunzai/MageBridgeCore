<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Model\Proxy;

use MageBridge\Component\MageBridge\Site\Model\Proxy\Adapter\CurlAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CurlTimeoutTest extends TestCase
{
    /**
     * @return array<string, array{mixed, int}>
     */
    public static function settings(): array
    {
        return [
            'configured'     => ['30', 30],
            'not set'        => [null, 120],
            'empty'          => ['', 120],
            'zero'           => ['0', 120],
            'negative value' => ['-5', 120],
        ];
    }

    #[DataProvider('settings')]
    public function testNeverWaitsWithoutALimit(mixed $setting, int $seconds): void
    {
        $this->assertSame($seconds, CurlAdapter::timeout($setting));
    }
}
