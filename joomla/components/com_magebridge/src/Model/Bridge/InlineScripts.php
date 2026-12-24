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
     * @param int $disableJsAll The "disable_js_all" setting: 1 loads none of Magento's script files and
     *                          2 only the listed ones, so what the inline scripts call may be missing
     *
     * @return string[]
     */
    public static function fromHeaders(array $headers, int $disableJsAll = 0): array
    {
        if ($disableJsAll === 1 || $disableJsAll === 2) {
            return [];
        }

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
