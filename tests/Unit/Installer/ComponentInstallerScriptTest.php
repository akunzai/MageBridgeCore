<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Installer;

use PHPUnit\Framework\TestCase;

$magebridgeInstallerScript = dirname(__DIR__, 3) . '/joomla/administrator/components/com_magebridge/script.magebridge.php';

if (!class_exists('com_magebridgeInstallerScript', false)) {
    require_once $magebridgeInstallerScript;
}

/**
 * Joomla builds its namespace map from <name>.xml and only falls back to com_<name>.xml. An install that
 * predates the namespaced component keeps a magebridge.xml without a namespace, which hides the new manifest.
 */
final class ComponentInstallerScriptTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/magebridge-manifest-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->dir);
    }

    public function testRemovesLegacyManifestWithoutNamespace(): void
    {
        file_put_contents($this->dir . '/magebridge.xml', '<extension><version>1.9.5456</version></extension>');
        file_put_contents($this->dir . '/com_magebridge.xml', '<extension><namespace path="src">MageBridge\Component\MageBridge</namespace></extension>');

        $this->assertTrue(\com_magebridgeInstallerScript::removeStaleManifest($this->dir));
        $this->assertFileDoesNotExist($this->dir . '/magebridge.xml');
        $this->assertFileExists($this->dir . '/com_magebridge.xml');
    }

    public function testKeepsLegacyManifestThatDeclaresANamespace(): void
    {
        file_put_contents($this->dir . '/magebridge.xml', '<extension><namespace path="src">MageBridge\Component\MageBridge</namespace></extension>');
        file_put_contents($this->dir . '/com_magebridge.xml', '<extension/>');

        $this->assertFalse(\com_magebridgeInstallerScript::removeStaleManifest($this->dir));
        $this->assertFileExists($this->dir . '/magebridge.xml');
    }

    public function testKeepsLegacyManifestWhenTheNewOneIsMissing(): void
    {
        file_put_contents($this->dir . '/magebridge.xml', '<extension><version>1.9.5456</version></extension>');

        $this->assertFalse(\com_magebridgeInstallerScript::removeStaleManifest($this->dir));
        $this->assertFileExists($this->dir . '/magebridge.xml');
    }

    /**
     * The update runs while the old manifest still hides the namespace, so the component classes do not exist yet.
     */
    public function testScriptDoesNotUseComponentClasses(): void
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/joomla/administrator/components/com_magebridge/script.magebridge.php');

        $this->assertIsString($source);
        $this->assertStringNotContainsString('use MageBridge\\', $source);
    }

    public function testUninstallLeavesTheOtherExtensionsToThePackage(): void
    {
        $adapter = new class () {
            public function getParent(): object
            {
                return new class () {
                    public function isPackageUninstall(): bool
                    {
                        return true;
                    }
                };
            }
        };

        // Reaching the database would fail here, because the unit suite does not load Joomla
        $this->assertTrue((new \com_magebridgeInstallerScript())->postflight('uninstall', $adapter));
    }

    public function testBundlePutsTheScriptNextToTheManifest(): void
    {
        file_put_contents($this->dir . '/com_demo.xml', '<extension type="component"><scriptfile>script.demo.php</scriptfile><files folder="site"><filename>demo.php</filename></files><administration><files folder="admin"><filename>script.demo.php</filename></files></administration></extension>');
        mkdir($this->dir . '/site');
        mkdir($this->dir . '/admin');
        file_put_contents($this->dir . '/site/demo.php', '<?php');
        file_put_contents($this->dir . '/admin/script.demo.php', '<?php');

        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, dirname(__DIR__, 3) . '/bundle.php', $this->dir . '/com_demo.xml', $this->dir . '/demo.zip'])), $output, $exitCode);

        foreach (['/site/demo.php', '/admin/script.demo.php'] as $file) {
            unlink($this->dir . $file);
        }
        rmdir($this->dir . '/site');
        rmdir($this->dir . '/admin');

        $this->assertSame(0, $exitCode, implode("\n", $output));

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($this->dir . '/demo.zip'));
        $this->assertNotFalse($zip->locateName('/com_demo.xml'));
        $this->assertNotFalse($zip->locateName('/script.demo.php'));
        $zip->close();
    }

    public function testDoesNothingWithoutALegacyManifest(): void
    {
        file_put_contents($this->dir . '/com_magebridge.xml', '<extension/>');

        $this->assertFalse(\com_magebridgeInstallerScript::removeStaleManifest($this->dir));
    }
}
