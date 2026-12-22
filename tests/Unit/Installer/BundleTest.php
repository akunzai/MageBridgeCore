<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Installer;

use PHPUnit\Framework\TestCase;

/**
 * An incomplete package must stop the build instead of being released.
 */
final class BundleTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/magebridge-bundle-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->dir);
    }

    public function testFailsWhenAListedFileIsMissing(): void
    {
        file_put_contents($this->dir . '/com_demo.xml', '<extension type="component"><files><filename>demo.php</filename></files></extension>');

        [$exitCode, $output] = $this->bundle();

        $this->assertNotSame(0, $exitCode);
        $this->assertStringContainsString('demo.php', $output);
    }

    public function testFailsWhenTheManifestIsMissing(): void
    {
        [$exitCode, $output] = $this->bundle();

        $this->assertNotSame(0, $exitCode);
        $this->assertStringContainsString('com_demo.xml', $output);
    }

    /**
     * @return array{int, string}
     */
    private function bundle(): array
    {
        $command = [PHP_BINARY, dirname(__DIR__, 3) . '/bundle.php', $this->dir . '/com_demo.xml', $this->dir . '/demo.zip'];
        exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $output, $exitCode);

        return [$exitCode, implode("\n", $output)];
    }
}
