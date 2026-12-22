<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Installer;

use PHPUnit\Framework\TestCase;

/**
 * On removal, Joomla finds each extension of a package by comparing the id in the package manifest with the
 * element it was installed under. An id that differs is skipped, and the extension stays installed.
 */
final class PackageManifestTest extends TestCase
{
    public function testEveryIdMatchesTheInstalledElement(): void
    {
        $joomla  = dirname(__DIR__, 3) . '/joomla';
        $package = simplexml_load_file($joomla . '/pkg_magebridge.xml');
        $this->assertNotFalse($package);
        $this->assertGreaterThan(0, count($package->files->file));

        foreach ($package->files->file as $file) {
            $id    = (string) $file['id'];
            $group = (string) $file['group'];

            $manifest = match ((string) $file['type']) {
                'component' => "$joomla/$id.xml",
                'module'    => "$joomla/modules/$id/$id.xml",
                'plugin'    => "$joomla/plugins/$group/$id/$id.xml",
                'template'  => "$joomla/templates/$id/templateDetails.xml",
                'library'   => "$joomla/libraries/$id/$id.xml",
                default     => '',
            };

            $this->assertFileExists($manifest, "$file is listed with id \"$id\"");
        }
    }
}
