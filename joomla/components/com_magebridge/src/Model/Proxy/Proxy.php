<?php

declare(strict_types=1);

namespace MageBridge\Component\MageBridge\Site\Model\Proxy;

defined('_JEXEC') or die;

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\Crypt\Cipher\Sodium as SodiumCipher;
use Joomla\Crypt\Crypt;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use MageBridge\Component\MageBridge\Administrator\Model\ConfigModel;
use MageBridge\Component\MageBridge\Site\Helper\MageBridgeHelper;
use MageBridge\Component\MageBridge\Site\Helper\UrlHelper;
use MageBridge\Component\MageBridge\Site\Model\Proxy\Adapter\CurlAdapter;

final class Proxy extends AbstractProxy
{
    public array $rawheaders = [];

    protected array $head = [];

    protected string $body = '';

    protected string $data = '';

    protected bool $redirect = false;

    protected bool $allow_redirects = true;

    protected ?string $redirectUrl = null;

    protected ?string $proxyError = null;

    protected int $httpStatus = 0;

    protected function encodeData($data)
    {
        if (empty($data)) {
            return $data;
        }

        if (is_array($data)) {
            foreach ($data as $index => $segment) {
                if (empty($segment['data'])) {
                    $data[$index] = $this->encode($segment);
                }
            }
        }

        return $data;
    }

    protected function isNonBridgeOutput($response): bool
    {
        // MageBridge specific content type
        if (!empty($this->head['headers']) && preg_match('/Content-Type: application\/magebridge/i', $this->head['headers'])) {
            return false;
        }

        // Valid JSON response with meta segment is valid bridge output
        if (is_array($response) && isset($response['meta'])) {
            return false;
        }

        if ($this->bridge->isAjax()) {
            return true;
        }

        if ($this->isValidResponse($response) === false) {
            $this->debug->notice('Empty decoded response suggests non-bridge output');

            return true;
        }

        if ($this->isContentTypeHtml() === false) {
            $this->debug->trace('Detecting non-HTML output in HTTP headers', $this->head['headers']);

            return true;
        }

        return false;
    }

    /**
     * Whether the page itself comes from Magento. Modules and plugins use the bridge on other pages too,
     * and what Magento answers there must not replace the page.
     */
    protected function isStorefrontRequest(): bool
    {
        return $this->app->isClient('site') && $this->input->getCmd('option') === 'com_magebridge';
    }

    protected function isContentTypeHtml(): bool
    {
        if (!empty($this->head['headers']) && preg_match('/Content-Type: (application|text)\/(xml|javascript|json|octetstream|pdf|x-pdf)/i', $this->head['headers'])) {
            return false;
        }

        return true;
    }

    protected function sendDirectOutputUrlResponse($response): void
    {
        $this->spoofHeaders($response);

        $status = RawOutput::status((string) ($this->head['headers'] ?? ''));

        if ($status >= 400) {
            http_response_code($status);
        }

        header('Content-Encoding: none');
        echo $response;

        $this->app->close();
    }

    protected function matchDirectOutputUrls(): bool
    {
        $directOutputUrls   = MageBridgeHelper::csvToArray(ConfigModel::load('direct_output'));
        $directOutputUrls[] = 'checkout/onepage/getAdditional';

        if (!empty($directOutputUrls)) {
            $currentUrl = UrlHelper::getRequest() ?? '';

            // Skip if no current URL (e.g. in admin backend)
            if ($currentUrl === '') {
                return false;
            }

            foreach ($directOutputUrls as $directOutputUrl) {
                $directOutputUrl = trim($directOutputUrl);

                if (!empty($directOutputUrl) && str_contains($currentUrl, $directOutputUrl)) {
                    $this->debug->trace('Detecting non-bridge output through MageBridge configuration', $directOutputUrl);

                    return true;
                }
            }
        }

        return false;
    }

    protected function getContentTypeFromHeader(): ?string
    {
        if (!preg_match('/Content-Type: (.*)/i', $this->head['headers'] ?? '', $match)) {
            return null;
        }

        return strtolower(trim($match[1]));
    }

    protected function convertUrl($url)
    {
        if (!preg_match('/^index\.php\?option=com/', $url)) {
            return null;
        }

        $newUrl = MageBridgeHelper::filterUrl($url);

        if (empty($newUrl)) {
            return null;
        }

        return Uri::root() . preg_replace('/^index\.php\?/', '', $newUrl);
    }

    public function getRedirectUrl(): ?string
    {
        return $this->redirectUrl;
    }

    public function setRedirectUrl($redirectUrl): void
    {
        $this->redirectUrl = $redirectUrl;
    }

    public function setAllowRedirects($allowRedirects): void
    {
        $this->allow_redirects = (bool) $allowRedirects;
    }

    public function getAllowRedirects(): bool
    {
        return $this->allow_redirects;
    }

    public function setRedirect($redirect): void
    {
        $this->redirect = (bool) $redirect;
    }

    public function getRedirect(): bool
    {
        return $this->redirect;
    }

    public function setHead($head): void
    {
        $this->head = $head;
    }

    public function getHead(): array
    {
        return $this->head;
    }

    public function setBody($body): void
    {
        $this->body = (string) $body;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function setData($data): void
    {
        $this->data = (string) $data;
    }

    public function getData(): string
    {
        return $this->data;
    }

    public function reset(): void
    {
        $this->rawheaders = [];
        $this->head       = [];
        $this->body       = '';
        $this->data       = '';
        $this->redirect   = false;
        $this->redirectUrl = null;
        $this->init       = self::CONNECTION_FALSE;
    }

    public function encodeRequest($data = null)
    {
        return $this->encodeData($data);
    }

    public function encodeResponse($data = null)
    {
        if (empty($data)) {
            return $data;
        }

        if (is_array($data)) {
            foreach ($data as $index => $segment) {
                if (!empty($segment['data'])) {
                    $data[$index]['data'] = json_encode($segment['data']);
                }
            }
        }

        return $data;
    }

    public function decodeResponse($data = null)
    {
        if (empty($data)) {
            return $data;
        }

        if (!is_array($data)) {
            $decoded = $this->decode($data);

            if ($decoded === false) {
                return $data;
            }

            $data = $decoded;
        }

        if (is_array($data)) {
            foreach ($data as $index => $segment) {
                if (!empty($segment['data']) && is_string($segment['data'])) {
                    $decoded = json_decode($segment['data'], true);

                    // Only replace if json_decode was successful (not null unless the input was literally "null")
                    // json_decode returns null for invalid JSON, so we need to check json_last_error
                    if (json_last_error() === JSON_ERROR_NONE && $decoded !== $segment['data']) {
                        $data[$index]['data'] = $decoded;
                    }
                }
            }
        }

        return $data;
    }

    public function fetch($force = false)
    {
        if ($this->init === self::CONNECTION_SUCCESS && $force === false) {
            return true;
        }

        $url = $this->bridge->getMagentoBridgeUrl();

        if (empty($url)) {
            $this->debug->error('Magento bridge URL is empty');
            $this->init = self::CONNECTION_ERROR;

            return false;
        }

        $adapter = $this->helper->getAdapter();

        if ($adapter === null) {
            $this->debug->error('No proxy adapter available');
            $this->init = self::CONNECTION_ERROR;

            return false;
        }

        $this->init = self::CONNECTION_FALSE;

        $adapter->setUrl($url);
        $adapter->setProxy($this);

        $data = $this->bridge->getRegister()->getPendingRegister();
        $data = $this->encodeRequest($data);

        $adapter->setData($data);
        $response = $adapter->send();
        $redirect = null;

        // A web server that moves the bridge itself, such as to HTTPS, wants the same POST again
        for ($repeats = 0; $response !== false; $repeats++) {
            $redirect = RedirectResponse::fromHeaders((string) ($this->head['headers'] ?? ''));
            $moved    = $redirect?->repeatedBridgeUrl($url);

            if ($moved === null || $repeats === 3) {
                break;
            }

            $url = $moved;
            $adapter->setUrl($url);
            $response = $adapter->send();
        }

        if ($response === false) {
            $this->init = self::CONNECTION_ERROR;

            return false;
        }

        if ($redirect !== null && $this->allow_redirects) {
            return $this->redirectVisitor($redirect);
        }

        $this->setData($response);
        $output   = (string) $response;
        $response = $this->decodeResponse($response);

        if ($this->isNonBridgeOutput($response)) {
            $headers = (string) ($this->head['headers'] ?? '');

            // A configured direct-output URL may answer with any status, but never with bridge data
            if (($this->matchDirectOutputUrls() && !RawOutput::isBridgeData($headers, $output))
                || RawOutput::isForBrowser($this->isStorefrontRequest(), $this->bridge->isAjax(), $headers, $output)) {
                $this->sendDirectOutputUrlResponse($output);

                return true;
            }

            $this->debug->warning('Proxy returned non-bridge output');
            $this->init = self::CONNECTION_ERROR;

            return false;
        }

        $this->bridge->store($response);

        $this->init = self::CONNECTION_SUCCESS;

        return true;
    }

    /**
     * Send the visitor to the page Magento redirects to. Ends the request, unless the redirect is of no use to a visitor.
     */
    protected function redirectVisitor(RedirectResponse $redirect): bool
    {
        $root    = $this->bridge->getJoomlaBridgeUrl();
        $request = $redirect->magentoRequest((string) $this->bridge->getMagentoUrl(), $root);

        if ($redirect->isBridgeEndpoint() || ($request === null && !$redirect->isWebUrl())) {
            $this->debug->error('Magento redirects the bridge to ' . $redirect->location);
            $this->init = self::CONNECTION_ERROR;

            return false;
        }

        foreach ($redirect->messages as $message) {
            $this->app->enqueueMessage($message['text'], $message['type']);
        }

        $target = $request === null ? $redirect->location : RedirectResponse::storefrontUrl($root, $request);

        $this->debug->notice('Redirecting the visitor to ' . $target);
        $this->app->redirect($target, $redirect->status);

        return true;
    }

    /**
     * Build the bridge by fetching data from Magento.
     *
     * @param array $register The pending register data to send
     *
     * @return array|false The response data or false on failure
     */
    public function build(array $register = [])
    {
        // Fetch data from Magento
        $result = $this->fetch();

        if ($result === false) {
            return false;
        }

        // Return the decoded response data
        $data = $this->getData();

        if (empty($data)) {
            return [];
        }

        return $this->decodeResponse($data);
    }

    public function isValidResponse($response): bool
    {
        return !empty($response);
    }

    public function spoofHeaders($response): void
    {
        if (empty($this->head['headers'])) {
            return;
        }

        foreach (ForwardedHeaders::fromRaw((string) $this->head['headers']) as $header) {
            header($header);
        }
    }

    public function getEncryptionCipher()
    {
        if (class_exists(SodiumCipher::class)) {
            return new SodiumCipher();
        }

        return new Crypt();
    }

    public function encrypt($string)
    {
        $cipher = $this->getEncryptionCipher();
        $key    = ConfigModel::load('encryption_key');

        if (empty($key)) {
            $key = ApplicationHelper::getHash('magebridge');
        }

        return $cipher->encrypt($string, $key);
    }

    public function decrypt($string)
    {
        $cipher = $this->getEncryptionCipher();
        $key    = ConfigModel::load('encryption_key');

        if (empty($key)) {
            $key = ApplicationHelper::getHash('magebridge');
        }

        return $cipher->decrypt($string, $key);
    }

    public function handleRedirect($response): bool
    {
        if ($this->redirect !== true || $this->allow_redirects !== true) {
            return false;
        }

        $this->setRedirect(false);

        if (!empty($this->redirectUrl)) {
            $redirectUrl = $this->redirectUrl;
        } elseif (!empty($response['meta']['redirect'])) {
            $redirectUrl = $response['meta']['redirect'];
        } else {
            $redirectUrl = null;
        }

        if ($redirectUrl === null) {
            return false;
        }

        $this->app->redirect($redirectUrl);

        return true;
    }

    public function handleMessages(): bool
    {
        $messages = $this->bridge->getMessages();

        if (empty($messages)) {
            return false;
        }

        foreach ($messages as $message) {
            if (empty($message['text'])) {
                continue;
            }

            $type = $message['type'] ?? 'message';
            $this->app->enqueueMessage($message['text'], $type);
        }

        return true;
    }

    public function handleErrors(): bool
    {
        $errors = $this->bridge->getErrors();

        if (empty($errors)) {
            return false;
        }

        foreach ($errors as $error) {
            $message = $error['message'] ?? Text::_('Unknown error');
            $this->app->enqueueMessage($message, 'error');
        }

        return true;
    }

    /**
     * Get content from remote URL for testing purposes.
     *
     * @param string $url The URL to fetch
     * @param array $params POST parameters
     * @param string $method HTTP method (get or post)
     *
     * @return string|null The response content or null on failure
     */
    public function getRemote(string $url, array $params = [], string $method = 'get'): ?string
    {
        $this->proxyError = null;
        $this->httpStatus = 0;

        if (!function_exists('curl_init')) {
            $this->proxyError = 'cURL is not available';

            return null;
        }

        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, CurlAdapter::timeout(ConfigModel::load('curl_timeout')));
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $this->allow_redirects);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);

        // POST method
        if (strtolower($method) === 'post' && !empty($params)) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }

        // SSL options - always disable verification for dev environments
        $ssl_noverify = (bool) ConfigModel::load('api_ssl_noverify', true);
        if ($ssl_noverify) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        }

        // HTTP authentication (if configured)
        $http_auth     = (bool) ConfigModel::load('http_authtype');
        $http_user     = (string) ConfigModel::load('http_user');
        $http_password = (string) ConfigModel::load('http_password');

        if ($http_auth && !empty($http_user)) {
            curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            curl_setopt($ch, CURLOPT_USERPWD, $http_user . ':' . $http_password);
        }

        // API authentication
        $api_user = (string) ConfigModel::load('api_user');
        $api_key  = (string) ConfigModel::load('api_key');

        if (!empty($api_user) && !empty($api_key)) {
            $params['api_user'] = $api_user;
            $params['api_key']  = $api_key;

            if (strtolower($method) === 'post') {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
            }
        }

        $response = curl_exec($ch);

        if ($response === false) {
            $this->proxyError = curl_error($ch);
            curl_close($ch);

            return null;
        }

        $this->httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return is_string($response) ? $response : null;
    }

    /**
     * Get the last proxy error message.
     */
    public function getProxyError(): ?string
    {
        return $this->proxyError;
    }

    /**
     * Get the HTTP status code from the last request.
     */
    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
