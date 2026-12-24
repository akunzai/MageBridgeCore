<?php

declare(strict_types=1);

namespace MageBridge\Component\MageBridge\Site\Model\Bridge;

defined('_JEXEC') or die;

/**
 * The inline head scripts that Magento sends next to its script files: cookie settings,
 * optional postcode countries, translations.
 */
final class InlineScripts
{
    /**
     * @param array<mixed> $headers The header data of the bridge response
     *
     * @return string[]
     */
    public static function fromHeaders(array $headers): array
    {
        $tags = [];

        foreach ((array) ($headers['custom'] ?? []) as $encoded) {
            if (!is_string($encoded)) {
                continue;
            }

            $tag = trim((string) base64_decode(strtr($encoded, '-_,', '+/=')));

            if ($tag === '') {
                continue;
            }

            // The page is on Joomla's host, so a Magento cookie domain would be rejected by the browser
            $tags[] = (string) preg_replace('/Mage\.Cookies\.domain[^;]+;/', 'Mage.Cookies.domain = null;', $tag);
        }

        return $tags;
    }
}
