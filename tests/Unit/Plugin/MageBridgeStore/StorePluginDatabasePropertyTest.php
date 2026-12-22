<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Plugin\MageBridgeStore;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Joomla's CMSPlugin constructor reads $this->db to fill it in. A plugin that redeclares the property with a
 * type and no default leaves it uninitialized at that point, and PHP raises an Error before the plugin's own
 * constructor runs.
 *
 * The plugins extend CMSPlugin, which the unit suite does not load, so these tests read the plugin source.
 */
final class StorePluginDatabasePropertyTest extends TestCase
{
    #[DataProvider('pluginProvider')]
    public function testDatabasePropertyHasNoTypeWithoutDefault(string $path): void
    {
        $source = file_get_contents($path);

        $this->assertIsString($source);
        $this->assertSame(0, preg_match('/\b(?:protected|public)\s+\??[\w\\\\]+\s+\$db\s*;/', $source), basename($path) . ' declares a typed $db without a default');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pluginProvider(): array
    {
        $cases = [];

        foreach (glob(dirname(__DIR__, 4) . '/joomla/plugins/*/*/src/Extension/*.php') ?: [] as $path) {
            $cases[substr($path, strlen(dirname(__DIR__, 4)) + 1)] = [$path];
        }

        ksort($cases);

        return $cases;
    }
}
