<?php

declare(strict_types=1);

namespace MageBridge\Component\MageBridge\Site\Model\Proxy;

defined('_JEXEC') or die;

/**
 * Magento answers some requests, such as AJAX calls and downloads, with its own output instead of bridge data.
 */
final class RawOutput
{
    /**
     * The HTTP status of the last header block cURL returned, or 0.
     */
    public static function status(string $headers): int
    {
        return preg_match_all('#^HTTP/\S+\s+(\d{3})#m', $headers, $matches) ? (int) end($matches[1]) : 0;
    }

    /**
     * Whether the output carries bridge data, which is for Joomla only and never for the browser.
     * Looked for anywhere: Magento can put it last, after a PHP notice. The "meta" segment is matched with
     * its type, because a plain "meta" key is common in the answers of other extensions.
     */
    public static function isBridgeData(string $headers, string $output): bool
    {
        return preg_match('#^Content-Type:\s*application/magebridge#mi', $headers) === 1
            || preg_match('/"meta"\s*:\s*\{\s*"type"\s*:\s*"meta"|"magento_(?:session|customer)"\s*:/', $output) === 1;
    }

    /**
     * Whether unrequested output can go to the browser as it is. An AJAX call may have an empty answer,
     * such as search suggestions without a match.
     */
    public static function isForBrowser(bool $isStorefront, bool $isAjax, string $headers, string $output): bool
    {
        return $isStorefront
            && ($output !== '' || $isAjax)
            && self::status($headers) === 200
            && !self::isBridgeData($headers, $output);
    }
}
