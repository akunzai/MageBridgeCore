<?php

declare(strict_types=1);

namespace MageBridge\Component\MageBridge\Site\Model\Proxy;

defined('_JEXEC') or die;

/**
 * A redirect that Magento answers with. The visitor's browser has to follow it: when the proxy follows it,
 * the second request carries no bridge data, and Magento answers with its own page.
 */
final class RedirectResponse
{
    /**
     * @param array<int, array{type: string, text: string}> $messages What Magento tells the visitor on the next page
     */
    private function __construct(
        public readonly int $status,
        public readonly string $location,
        public readonly array $messages
    ) {
    }

    /**
     * Read the last header block cURL returned.
     */
    public static function fromHeaders(string $headers): ?self
    {
        $status = RawOutput::status($headers);

        if (!in_array($status, [301, 302, 303, 307, 308], true)) {
            return null;
        }

        $blocks = preg_split('#^(?=HTTP/\S+\s+\d{3})#m', $headers) ?: [];
        $block  = (string) end($blocks);

        if (preg_match('/^Location:[ \t]*([^\r\n]*)/mi', $block, $match) !== 1 || trim($match[1]) === '') {
            return null;
        }

        preg_match_all('/^X-MageBridge-(Notice|Warning|Error):[ \t]*([^\s]+)/mi', $block, $lines, PREG_SET_ORDER);
        $messages = [];

        foreach ($lines as $line) {
            $text = trim((string) base64_decode($line[2], true));

            if ($text !== '' && preg_match('//u', $text) === 1) {
                $messages[] = ['type' => strtolower($line[1]), 'text' => $text];
            }
        }

        return new self($status, trim($match[1]), $messages);
    }

    /**
     * The Magento request ("customer/account/login/") this redirect leads to, or null when it leads elsewhere.
     *
     * @param string $magentoUrl The address of Magento
     * @param string $joomlaUrl The address of the storefront, which Magento puts before its own paths. It can end in
     *                          a query ("https://example.com/store?view=root"), so the result is no valid address.
     */
    public function magentoRequest(string $magentoUrl, string $joomlaUrl = ''): ?string
    {
        $path = null;

        if (preg_match('#^/(?!/)#', $this->location) === 1) {
            $root = (string) parse_url($magentoUrl, PHP_URL_PATH);
            $path = str_starts_with($this->location, $root) ? substr($this->location, strlen($root)) : ltrim($this->location, '/');
        }

        foreach (array_filter([$magentoUrl, $joomlaUrl]) as $base) {
            $base = preg_quote((string) preg_replace('#^https?://#i', '', rtrim($base, '/')), '#');

            if ($path === null && preg_match('#^https?://' . $base . '(?:/|(?=[?\#])|$)(.*)$#i', $this->location, $match) === 1) {
                $path = $match[1];
            }
        }

        if ($path === null) {
            return null;
        }

        $path = (string) preg_replace('#^[/\\\\]*(?:(?:index|magebridge)\.php(?:/|$))?[/\\\\]*#', '', $path);

        // UrlHelper::route() takes a request that looks like an address for one, and would send the visitor there
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $path) === 1) {
            return '';
        }

        // Magento serves files itself, the bridge does not
        if ($this->isWebUrl() && preg_match('#^(?:media|skin|js)/#', $path) === 1) {
            return null;
        }

        $path = (string) preg_replace('/(?<=[?&])_{0,3}SID=[^&\#]*(?:&|(?=\#)|$)/i', '', $path);

        return (string) preg_replace('/[?&]+(?=\#|$)/', '', $path);
    }

    /**
     * The storefront address of a Magento request.
     *
     * The request is one encoded value. UrlHelper::route() would mix its query and fragment with those of Joomla.
     *
     * @param string $rootUrl The address of the storefront, with or without a query
     */
    public static function storefrontUrl(string $rootUrl, string $request): string
    {
        [$request, $fragment] = explode('#', $request, 2) + [1 => ''];
        $url = (string) preg_replace('/[?&]request=$/', '', $rootUrl);

        if ($request !== '') {
            $url .= (str_contains($url, '?') ? '&' : '?') . 'request=' . str_replace('%2F', '/', rawurlencode($request));
        }

        return $fragment === '' ? $url : $url . '#' . $fragment;
    }

    /**
     * Where the bridge has to repeat its POST, or null. Only 307 and 308 ask for that, and the bridge data holds the
     * API credentials, so it stays on the same site ("www." aside) and never goes from HTTPS to HTTP.
     */
    public function repeatedBridgeUrl(string $bridgeUrl): ?string
    {
        if (!in_array($this->status, [307, 308], true) || !$this->isBridgeEndpoint() || !$this->isWebUrl()) {
            return null;
        }

        $site   = static fn (string $url): string => (string) preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
        $secure = static fn (string $url): bool => stripos($url, 'https://') === 0;

        if ($site($this->location) !== $site($bridgeUrl) || ($secure($bridgeUrl) && !$secure($this->location))) {
            return null;
        }

        return $this->location;
    }

    /**
     * Whether the redirect is about the bridge itself, such as HTTP to HTTPS, and not about the requested page.
     */
    public function isBridgeEndpoint(): bool
    {
        return preg_match('#/magebridge\.php(?:[?\#]|$)#', $this->location) === 1;
    }

    /**
     * Whether the browser may be sent to the location as it is.
     */
    public function isWebUrl(): bool
    {
        return preg_match('#^https?://[^/\s]+#i', $this->location) === 1;
    }
}
