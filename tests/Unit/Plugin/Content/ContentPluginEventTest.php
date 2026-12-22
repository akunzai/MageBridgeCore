<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Plugin\Content;

use PHPUnit\Framework\TestCase;

/**
 * The content plugin subscribes through SubscriberInterface, so Joomla calls its handler with a single event
 * object. A handler that still declares the legacy positional parameters raises an ArgumentCountError whenever
 * a page renders article content.
 *
 * The plugin extends CMSPlugin, which the unit suite does not load, so these tests read the plugin source.
 */
final class ContentPluginEventTest extends TestCase
{
    private const PLUGIN = '/joomla/plugins/content/magebridge/src/Extension/ContentPlugin.php';
    private const BLOCK = '/joomla/components/com_magebridge/src/Model/Bridge/Block.php';

    public function testOnContentPrepareTakesOnlyTheEventObject(): void
    {
        $source = $this->source();

        $this->assertSame(1, preg_match('/function\s+onContentPrepare\s*\(([^)]*)\)/', $source, $matches), 'onContentPrepare() is not defined');
        $this->assertSame('ContentPrepareEvent $event', trim($matches[1]));
        $this->assertStringContainsString('use Joomla\CMS\Event\Content\ContentPrepareEvent;', $source);
    }

    public function testEverySubscribedHandlerIsDefined(): void
    {
        $source = $this->source();

        $this->assertSame(1, preg_match('/getSubscribedEvents\(\)[^{]*\{\s*return\s*\[(.*?)\];/s', $source, $matches));
        $this->assertSame(1, preg_match_all("/=>\s*'(\w+)'/", $matches[1], $handlers));

        foreach ($handlers[1] as $handler) {
            $this->assertSame(1, preg_match('/function\s+' . $handler . '\s*\(/', $source), $handler . ' is subscribed but not defined');
        }
    }

    /**
     * Block content is the bridge's own source of this event; any other event class fails the handler's type.
     */
    public function testBlockDispatchesTheEventTheHandlerAccepts(): void
    {
        $source = $this->source(self::BLOCK);

        $this->assertSame(1, preg_match("/new\s+(\w+)\('onContentPrepare',\s*\[(.*?)\]\)/s", $source, $matches));
        $this->assertSame('ContentPrepareEvent', $matches[1]);
        $this->assertStringContainsString('\'subject\' => $item', $matches[2]);
        $this->assertStringContainsString('use Joomla\CMS\Event\Content\ContentPrepareEvent;', $source);
    }

    private function source(string $path = self::PLUGIN): string
    {
        $source = file_get_contents(dirname(__DIR__, 4) . $path);
        $this->assertIsString($source);

        return $source;
    }
}
