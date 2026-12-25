<?php

declare(strict_types=1);

namespace MageBridge\Tests\Unit\Plugin\System;

use PHPUnit\Framework\TestCase;

/**
 * Tests for System MageBridge Plugin.
 *
 * Since SystemPlugin depends heavily on Joomla system,
 * we test pure logic using testable implementations.
 */
final class SystemPluginTest extends TestCase
{
    /**
     * Test isSecureConnection returns true when standard SSL.
     */
    public function testIsSecureConnectionReturnsTrueWhenStandardSsl(): void
    {
        $plugin = new TestableSystemPlugin();
        $plugin->setUriSsl(true);

        $this->assertTrue($plugin->isSecureConnection());
    }

    /**
     * Test isSecureConnection returns true with reverse proxy HTTPS header.
     */
    public function testIsSecureConnectionReturnsTrueWithReverseProxyHeader(): void
    {
        $plugin = new TestableSystemPlugin();
        $plugin->setUriSsl(false);
        $plugin->setForwardedProto('https');

        $this->assertTrue($plugin->isSecureConnection());
    }

    /**
     * Test isSecureConnection returns true with uppercase HTTPS header.
     */
    public function testIsSecureConnectionReturnsTrueWithUppercaseHeader(): void
    {
        $plugin = new TestableSystemPlugin();
        $plugin->setUriSsl(false);
        $plugin->setForwardedProto('HTTPS');

        $this->assertTrue($plugin->isSecureConnection());
    }

    /**
     * Test isSecureConnection returns false when not secure.
     */
    public function testIsSecureConnectionReturnsFalseWhenNotSecure(): void
    {
        $plugin = new TestableSystemPlugin();
        $plugin->setUriSsl(false);
        $plugin->setForwardedProto('');

        $this->assertFalse($plugin->isSecureConnection());
    }

    /**
     * Test isSecureConnection returns false with HTTP header.
     */
    public function testIsSecureConnectionReturnsFalseWithHttpHeader(): void
    {
        $plugin = new TestableSystemPlugin();
        $plugin->setUriSsl(false);
        $plugin->setForwardedProto('http');

        $this->assertFalse($plugin->isSecureConnection());
    }

    /**
     * Test isBehindReverseProxy returns true with X-Forwarded-Proto.
     */
    public function testIsBehindReverseProxyReturnsTrueWithForwardedProto(): void
    {
        $plugin = new TestableSystemPlugin();
        $plugin->setForwardedProto('https');

        $this->assertTrue($plugin->isBehindReverseProxy());
    }

    /**
     * Test isBehindReverseProxy returns true with X-Forwarded-For.
     */
    public function testIsBehindReverseProxyReturnsTrueWithForwardedFor(): void
    {
        $plugin = new TestableSystemPlugin();
        $plugin->setForwardedFor('192.168.1.1');

        $this->assertTrue($plugin->isBehindReverseProxy());
    }

    /**
     * Test isBehindReverseProxy returns true with X-Real-IP.
     */
    public function testIsBehindReverseProxyReturnsTrueWithRealIp(): void
    {
        $plugin = new TestableSystemPlugin();
        $plugin->setRealIp('192.168.1.1');

        $this->assertTrue($plugin->isBehindReverseProxy());
    }

    /**
     * Test isBehindReverseProxy returns false when no headers.
     */
    public function testIsBehindReverseProxyReturnsFalseWhenNoHeaders(): void
    {
        $plugin = new TestableSystemPlugin();

        $this->assertFalse($plugin->isBehindReverseProxy());
    }

    /**
     * Test isApiOrJsonView returns true for ajax view.
     */
    public function testIsApiOrJsonViewReturnsTrueForAjaxView(): void
    {
        $plugin = new TestableSystemPlugin();

        $this->assertTrue($plugin->isApiOrJsonView('ajax', 'list', 'display'));
        $this->assertTrue($plugin->isApiOrJsonView('jsonrpc', 'list', 'display'));
    }

    /**
     * Test isApiOrJsonView returns true for ajax controller.
     */
    public function testIsApiOrJsonViewReturnsTrueForAjaxController(): void
    {
        $plugin = new TestableSystemPlugin();

        $this->assertTrue($plugin->isApiOrJsonView('products', 'list', 'ajax'));
        $this->assertTrue($plugin->isApiOrJsonView('products', 'list', 'jsonrpc'));
    }

    /**
     * Test isApiOrJsonView returns true for json task.
     */
    public function testIsApiOrJsonViewReturnsTrueForJsonTask(): void
    {
        $plugin = new TestableSystemPlugin();

        $this->assertTrue($plugin->isApiOrJsonView('products', 'ajax', 'display'));
        $this->assertTrue($plugin->isApiOrJsonView('products', 'json', 'display'));
    }

    /**
     * Test isApiOrJsonView returns false for regular view.
     */
    public function testIsApiOrJsonViewReturnsFalseForRegularView(): void
    {
        $plugin = new TestableSystemPlugin();

        $this->assertFalse($plugin->isApiOrJsonView('products', 'list', 'display'));
        $this->assertFalse($plugin->isApiOrJsonView('root', 'default', 'view'));
    }
}

/**
 * Testable implementation of System MageBridge Plugin without Joomla dependencies.
 */
class TestableSystemPlugin
{
    private bool $uriSsl = false;
    private string $forwardedProto = '';
    private string $forwardedFor = '';
    private string $realIp = '';

    /**
     * Set URI SSL state.
     */
    public function setUriSsl(bool $ssl): void
    {
        $this->uriSsl = $ssl;
    }

    /**
     * Set X-Forwarded-Proto header value.
     */
    public function setForwardedProto(string $proto): void
    {
        $this->forwardedProto = $proto;
    }

    /**
     * Set X-Forwarded-For header value.
     */
    public function setForwardedFor(string $for): void
    {
        $this->forwardedFor = $for;
    }

    /**
     * Set X-Real-IP header value.
     */
    public function setRealIp(string $ip): void
    {
        $this->realIp = $ip;
    }

    /**
     * Check if the current request is using SSL.
     */
    public function isSecureConnection(): bool
    {
        if ($this->uriSsl) {
            return true;
        }

        if (strtolower($this->forwardedProto) === 'https') {
            return true;
        }

        return false;
    }

    /**
     * Check if running behind a reverse proxy.
     */
    public function isBehindReverseProxy(): bool
    {
        return !empty($this->forwardedProto)
            || !empty($this->forwardedFor)
            || !empty($this->realIp);
    }

    /**
     * Check if view/task/controller indicates API or JSON request.
     */
    public function isApiOrJsonView(string $view, string $task, string $controller): bool
    {
        $apiViews = ['ajax', 'jsonrpc'];

        if (in_array($view, $apiViews)) {
            return true;
        }

        if (in_array($task, $apiViews) || in_array($task, ['json'])) {
            return true;
        }

        if (in_array($controller, $apiViews)) {
            return true;
        }

        return false;
    }
}
