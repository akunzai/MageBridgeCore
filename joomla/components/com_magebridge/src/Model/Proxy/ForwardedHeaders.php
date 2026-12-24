<?php

declare(strict_types=1);

namespace MageBridge\Component\MageBridge\Site\Model\Proxy;

defined('_JEXEC') or die;

/**
 * The response headers of Magento that describe the output, for output that goes to the browser as it is.
 */
final class ForwardedHeaders
{
    /**
     * @return string[]
     */
    public static function fromRaw(string $headers): array
    {
        preg_match_all('/^Content-(?:Type|Disposition):[^\r\n]*/mi', $headers, $matches);

        return $matches[0];
    }
}
