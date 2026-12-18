<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Magento\Template;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * OpenMage 20 removed Mage_Core_Block_Abstract::htmlEscape(). Varien_Object::__call() answers an
 * unknown method with a Varien_Exception, so a template that still calls it fails when it renders.
 */
final class OpenMageTemplateApiTest extends TestCase
{
    #[DataProvider('templateProvider')]
    public function testTemplateDoesNotCallRemovedHtmlEscape(string $template): void
    {
        $source = file_get_contents($template);

        $this->assertIsString($source);
        $this->assertSame(0, preg_match('/->htmlEscape\s*\(/', $source), $template . ' calls the removed htmlEscape()');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function templateProvider(): array
    {
        $root = dirname(__DIR__, 4) . '/magento/app/design';
        $cases = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'phtml') {
                $cases[substr($file->getPathname(), strlen($root) + 1)] = [$file->getPathname()];
            }
        }

        ksort($cases);

        return $cases;
    }
}
