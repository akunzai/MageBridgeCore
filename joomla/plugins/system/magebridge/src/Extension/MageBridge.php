<?php

declare(strict_types=1);

/**
 * Joomla! MageBridge - System plugin.
 *
 * @author    Yireo (info@yireo.com)
 * @copyright Copyright 2016
 * @license   GNU Public License
 *
 * @link      https://www.yireo.com
 *
 * @todo      : plgSystemMageBridgeHelperJavascript
 * @todo      : plgSystemMageBridgeHelperSsl
 */

namespace MageBridge\Plugin\System\MageBridge\Extension;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Input\Input;
use MageBridge\Component\MageBridge\Administrator\Model\ConfigModel;
use MageBridge\Component\MageBridge\Site\Helper\DebugHelper;
use MageBridge\Component\MageBridge\Site\Helper\EncryptionHelper;
use MageBridge\Component\MageBridge\Site\Helper\TemplateHelper;
use MageBridge\Component\MageBridge\Site\Helper\UrlHelper;
use MageBridge\Component\MageBridge\Site\Library\MageBridge as MageBridgeLib;
use MageBridge\Component\MageBridge\Site\Model\Proxy\Proxy;
use MageBridge\Component\MageBridge\Site\Model\User\SsoModel;
use Yireo\Helper\PathHelper;

defined('_JEXEC') or die('Restricted access');

/**
 * MageBridge System Plugin.
 */
class MageBridge extends CMSPlugin
{
    /**
     * @var CMSApplication
     */
    protected $app;

    /**
     * @var Document
     */
    protected $doc;

    /**
     * @var Input
     */
    protected $input;

    /**
     * Initialize.
     */
    public function initialize()
    {
        /** @var CMSApplication $app */
        $app = Factory::getApplication();
        $this->app = $app;

        // Only get document if not in console application
        if (method_exists($app, 'getDocument')) {
            $this->doc = $app->getDocument();
        }

        $this->input = $app->input;
        $this->replaceClasses();
        $this->loadLanguage();
    }

    /**
     * Event onAfterInitialise.
     */
    public function onAfterInitialise()
    {
        // Don't do anything if MageBridge is not enabled
        if ($this->isEnabled() === false) {
            return false;
        }

        // Include JForm elements
        $this->loadJform();

        // NewRelic support
        $this->loadNewRelic();

        // Perform actions on the frontend
        if ($this->app->isClient('site')) {
            // Deny iframes
            if ($this->params->get('deny_iframe')) {
                header('X-Frame-Options: DENY');
            }

            // Hard-spoof all MageBridge SEF URLs (for sh404SEF)
            if ($this->getParam('spoof_sef', 0) == 1) {
                $current_url = preg_replace('/\.html$/', '', $_SERVER['REQUEST_URI']);
                $root_item = UrlHelper::getRootItem();
                $root_item_id = ($root_item) ? $root_item->id : null;
                $bridge_url = Route::_('index.php?option=com_magebridge&view=root&Itemid=' . $root_item_id, false);

                if (substr($current_url, 0, strlen($bridge_url)) == $bridge_url) {
                    $request = substr_replace($current_url, '', 0, strlen($bridge_url));
                    $this->input->set('option', 'com_magebridge');
                    $this->input->set('view', 'root');
                    $this->input->set('Itemid', $root_item_id);
                    $this->input->set('request', $request);
                }
            }

            // Detect an user-login without remember-me tick
            if ($this->app->getInput()->getString('option') == 'com_users' && $this->app->getInput()->getString('task') == 'user.login') {
                $username = $this->app->getInput()->getString('username');
                $password = $this->app->getInput()->getString('password');
                $remember = $this->app->getInput()->getString('remember');

                if (!empty($username) && !empty($password) && empty($remember)) {
                    $_COOKIE['persistent_shopping_cart'] = null;
                }
            }
        }
    }

    /**
     * Event onAfterRoute.
     */
    public function onAfterRoute()
    {
        // Don't do anything if MageBridge is not enabled
        if ($this->isEnabled() == false) {
            return;
        }

        /** @var CMSApplication */
        $app = $this->app;
        if ($app->isClient('site')) {
            // Check for a different template
            $template = $this->loadConfig('template');

            if (!empty($template) && $app->input->getCmd('option') == 'com_magebridge') {
                // @todo: Include the second argument "styleParams" as well, and make sure it works under RocketTheme
                // @phpstan-ignore-next-line method.notFound
                $app->setTemplate($template);
            }

            // Check for a different mobile-template
            $mobile_template = $this->loadConfig('mobile_joomla_theme');

            if (!empty($mobile_template) && TemplateHelper::isMobile() && $app->input->getCmd('option') == 'com_magebridge') {
                // @phpstan-ignore-next-line method.notFound
                $app->setTemplate($mobile_template);
            }

            // Redirect to SSL or non-SSL if needed
            $this->redirectSSL();

            // Redirect to SEF or non-SEF if needed
            $this->redirectNonSef();

            // Redirect to the URL replacement
            $this->redirectUrlReplacement();

            // Redirect com_user
            $this->redirectComUser();

            // Handle any queued tasks
            $this->handleQueue();

            // Spoof the Magento login-form
            if ($this->getParam('spoof_magento_login', 0) == 1) {
                if ($this->spoofMagentoLoginForm() == true) {
                    return;
                }
            }

            // Backend actions
        } else {
            if ($this->app->isClient('administrator')) {
                // Handle SSO checks (currently disabled - see handleSsoChecks method)
                // $this->handleSsoChecks();
            }
        }
    }

    /**
     * Event onAfterDispatch.
     */
    public function onAfterDispatch()
    {
        // Don't do anything if MageBridge is not enabled
        if ($this->isEnabled() == false) {
            return;
        }

        // Display the component-only on specific pages
        /*
        $pages = array(
            'catalog/product/gallery/id/*',
            'catalog/product_compare/index',
        );

        if (MageBridgeTemplateHelper::isPage($pages)) {
            $this->input->set('tmpl', 'component');
        }
        */

        // Perform actions on the frontend
        if ($this->app->isClient('site') && $this->doc !== null && $this->doc->getType() == 'html') {
            // Add the debugging bar if configured
            $debugHelper = new DebugHelper();
            $debugHelper->addDebugBar();
        }
    }


    /**
     * Event onAfterRender.
     */
    public function onAfterRender()
    {
        // Don't do anything if MageBridge is not enabled
        if ($this->isEnabled() == false) {
            return false;
        }

        $this->storeHttpReferer();
    }

    private function storeHttpReferer()
    {
        // Store the HTTP-referer
        $bridge = MageBridgeLib::getBridge();

        if (method_exists($bridge, 'storeHttpReferer')) {
            MageBridgeLib::getBridge()
                ->storeHttpReferer();
        }
    }

    /**
     * Include JForm namespace.
     */
    private function loadJform()
    {
        if ($this->app->isClient('site')) {
            return;
        }
        Form::addFieldPath(PathHelper::getAdministratorPath() . '/components/com_magebridge/fields');
    }

    /**
     * Add some functions for NewRelic.
     */
    private function loadNewRelic()
    {
        if (extension_loaded('newrelic_add_custom_tracer')) {
            newrelic_add_custom_tracer(Proxy::class . '::getCURL');
        }
    }

    /**
     * Method to redirect non-SEF URLs if enabled.
     */
    private function redirectNonSef()
    {
        // Initialize variables
        $uri = Uri::getInstance();
        $post = $this->input->post->getArray();
        $enabled = $this->getParam('enable_nonsef_redirect', 1);

        /** @var CMSApplication */
        $app = Factory::getApplication();

        // Redirect non-SEF URLs to their SEF-equivalent
        if (
            $enabled == 1 && empty($post) && $app->getConfig()
            ->get('sef') == 1 && $this->input->getCmd('option') == 'com_magebridge'
        ) {
            $request = str_replace($uri->base(), '', $uri->toString());

            // Detect the MageBridge component
            if (preg_match('/^index.php\?option=com_magebridge/', $request)) {
                $view = $this->app->getInput()->getCmd('view');
                $controller = $this->app->getInput()->getCmd('controller');
                $task = $this->app->getInput()->getCmd('task');

                if ($request != Route::_($request) && $view != 'ajax' && $view != 'jsonrpc' && $view != 'block' && $controller != 'jsonrpc' && $task != 'login') {
                    $request = UrlHelper::getSefUrl($request);
                    $this->app->redirect($request);
                    $this->app->close();
                }
            } else {
                if ($this->loadConfig('enforce_rootmenu') == 1 && !empty($request)) {
                    $url = UrlHelper::route(UrlHelper::getRequest());

                    if (!preg_match('/^\//', $request)) {
                        $request = '/' . $request;
                    }

                    if ($request != $url && $this->app->getInput()->getCmd('view') != 'ajax' && !preg_match('/\/?/', $url)) {
                        $this->app->redirect($url);
                        $this->app->close();
                    }
                }
            }
        }
    }

    /**
     * Method to redirect to URL replacements.
     */
    private function redirectUrlReplacement()
    {
        // Initialize variables
        $enabled = $this->getParam('enable_urlreplacement_redirect', 1);
        $post = $this->input->post->getArray();

        // Exit if disabled or if we are not within the MageBridge component
        if ($enabled == 0 || !empty($post) || $this->input->getCmd('option') != 'com_magebridge') {
            return;
        }

        // Fetch the replacements and check whether the current URL is part of it
        $replacement_urls = UrlHelper::getReplacementUrls();

        if (!empty($replacement_urls)) {
            foreach ($replacement_urls as $replacement_url) {
                $source = $replacement_url->source;
                $destination = $replacement_url->destination;

                // Prepare the source URL
                if ($replacement_url->source_type == 0) {
                    $source = UrlHelper::route($source);
                    $source = preg_replace('/\/$/', '', $source);
                }

                $source = str_replace('/', '\/', $source);
                $source = preg_replace('/^(http|https)/', '', $source);

                // Prepare the destination URL
                if (preg_match('/^index\.php\?option=/', $destination)) {
                    $destination = Route::_($destination);
                }

                // Fix the destination URL to be a FQDN
                if (!preg_match('/^(http|https)\:\/\//', $destination)) {
                    $destination = Uri::base() . $destination;
                }

                if ($replacement_url->source_type == 1 && preg_match('/' . $source . '/', Uri::current())) {
                    header('Location: ' . $destination);
                    exit;
                } else {
                    if ($replacement_url->source_type == 0 && preg_match('/' . $source . '$/', Uri::current())) {
                        header('Location: ' . $destination);
                        exit;
                    }
                }
            }
        }
    }

    /**
     * Method to redirect com_user if enabled.
     */
    private function redirectComUser()
    {
        // Initialize variables
        $enabled = $this->getParam('enable_comuser_redirect', 0);
        $post = $this->input->post->getArray();
        $option = $this->input->getCmd('option');

        // Redirect com_user links
        if ($enabled == 1 && empty($post) && in_array($option, ['com_user', 'com_users'])) {
            $this->doRedirect('view', 'login', 'customer/account/login');
            $this->doRedirect('view', 'register', 'customer/account/login');
            $this->doRedirect('task', 'register', 'customer/account/login');
            $this->doRedirect('view', 'remind', 'customer/account/forgotpassword');
            $this->doRedirect('view', 'reset', 'customer/account/forgotpassword');
            $this->doRedirect('view', 'user', 'customer/account');
            $this->doRedirect('task', 'edit', 'customer/account');
        }
    }

    /**
     * Handle SSO checks.
     *
     * @note This method is currently disabled
     *
     * @phpstan-ignore-next-line method.unused
     */
    private function handleSsoChecks()
    {
        // Disabled - uncomment below code to enable SSO checks
        // if ($this->input->getCmd('task') == 'login') {
        //     $user = Factory::getApplication()->getIdentity();
        //
        //     if (!$user->guest) {
        //         SsoModel::getInstance()->checkSSOLogin();
        //         $this->app->close();
        //     }
        // }
    }

    /**
     * Handle task queues.
     */
    private function handleQueue()
    {
        /** @var CMSApplication */
        $app = Factory::getApplication();

        // Get the current session
        $session = $app->getSession();

        // Check whether some request is in the queue
        $tasks = $session->get('com_magebridge.task_queue');

        // Save the task queue in the session
        $session->set('com_magebridge.task_queue', $tasks);
    }

    /**
     * Check if the current request is using SSL.
     * This method considers reverse proxy headers (X-Forwarded-Proto).
     */
    private function isSecureConnection(): bool
    {
        $uri = Uri::getInstance();

        // Check standard SSL detection
        if ($uri->isSSL()) {
            return true;
        }

        // Check for reverse proxy headers
        $forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
        if (strtolower($forwardedProto) === 'https') {
            return true;
        }

        return false;
    }

    /**
     * Check if running behind a reverse proxy.
     */
    private function isBehindReverseProxy(): bool
    {
        return !empty($_SERVER['HTTP_X_FORWARDED_PROTO'])
            || !empty($_SERVER['HTTP_X_FORWARDED_FOR'])
            || !empty($_SERVER['HTTP_X_REAL_IP']);
    }

    /**
     * Method to set SSL if needed.
     */
    private function redirectSSL()
    {
        // Get system variables
        $uri = Uri::getInstance();
        $enforce_ssl = (int) $this->loadConfig('enforce_ssl');
        $post = $this->input->post->getArray();

        // Match situation where we don't want to redirect
        if (!empty($post)) {
            return false;
        }

        if (in_array($this->input->getCmd('view'), ['ajax', 'jsonrpc'])) {
            return false;
        }

        if (in_array($this->input->getCmd('task'), ['ajax', 'json'])) {
            return false;
        }

        if (in_array($this->input->getCmd('controller'), ['ajax', 'jsonrpc'])) {
            return false;
        }

        // Check the Menu-Item settings
        $menu = $this->app->getMenu();
        /** @var MenuItem */
        $active = $menu->getActive();

        if (!empty($active)) {
            $secureMenuItem = ($active->getParams()->get('secure', 0) == 1) ? true : false;
        } else {
            $secureMenuItem = false;
        }

        // Check if SSL should be forced
        if ($this->isSecureConnection() === false && $this->getParam('enable_ssl_redirect', 1) == 1) {
            // Determine whether to do a redirect
            $redirect = false;

            // Do not redirect if SSL is disabled
            if ($enforce_ssl == 0) {
                $redirect = false;

                // Set the redirect for the entire Joomla! site
            } else {
                if ($enforce_ssl == 1) {
                    $redirect = true;

                    // Set the redirect for MageBridge only
                } else {
                    if ($enforce_ssl == 2) {
                        // MageBridge links
                        if ($this->input->getCmd('option') == 'com_magebridge') {
                            // Prevent redirection when doing Single Sign On
                            if ($this->input->getCmd('task') != 'login') {
                                $redirect = true;
                            }
                        } else {
                            if ($secureMenuItem == 1) {
                                $redirect = true;
                            }
                        }
                    } else {
                        if ($enforce_ssl == 3) {
                            if ($this->input->getCmd('option') == 'com_magebridge') {
                                $redirect = (UrlHelper::isSSLPage()) ? true : false;
                            } else {
                                if ($secureMenuItem == 1) {
                                    $redirect = true;
                                }
                            }
                        }
                    }
                }
            }

            // Redirect to SSL
            if ($redirect == true) {
                $uri->setScheme('https');
                $this->app->redirect($uri->toString());
                $this->app->close();
            }

            // Check if non-SSL should be forced
            // NOTE: Disable non-SSL redirect when behind a reverse proxy to prevent redirect loops
        } elseif (!$this->isBehindReverseProxy()) {
            if ($this->isSecureConnection() === true && $this->getParam('enable_nonssl_redirect', 1) == 1) {
                // Determine whether to do a redirect
                $redirect = false;
                $components = ['com_magebridge', 'com_scriptmerge'];

                // Set the redirect if SSL is disabled
                if ($enforce_ssl == 0) {
                    $redirect = true;

                    // Do not redirect if SSL is set for the entire site
                } else {
                    if ($enforce_ssl == 1) {
                        $redirect = false;

                        // Do redirect if SSL is set for the shop only
                    } else {
                        if ($enforce_ssl == 2) {
                            if (!in_array($this->input->getCmd('option'), $components)) {
                                $redirect = true;
                                if ($secureMenuItem == 1) {
                                    $redirect = false;
                                }
                            }

                            // Set the redirect if SSL is only enabled for MageBridge
                        } else {
                            if ($enforce_ssl == 3) {
                                if ($this->input->getCmd('option') == 'com_magebridge') {
                                    $redirect = (UrlHelper::isSSLPage()) ? false : true;
                                } else {
                                    $redirect = true;
                                    if ($secureMenuItem == 1) {
                                        $redirect = false;
                                    }
                                }
                            }
                        }
                    }
                }

                if ($redirect == true) {
                    $uri->setScheme('http');
                    $this->app->redirect($uri->toString());
                    $this->app->close();
                }
            }
        }
    }

    /**
     * Spoof the Magento login-form.
     *
     * @return bool
     */
    private function spoofMagentoLoginForm()
    {
        // Fetch important variables
        $login = $this->input->post->get('login', [], 'array');
        $option = $this->input->getCmd('option');

        // Detect a Magento login-POST
        if ($option == 'com_magebridge' && !empty($login['username']) && !empty($login['password'])) {
            // Convert the Magento POST into Joomla! POST-credentials
            $credentials = [
                'username' => $login['username'],
                'password' => $login['password'],
            ];

            // Try to login into the Joomla! application
            $rt = $this->app->login($credentials);

            // If the login is successful, we do not submit build the bridge any further, but redirect right away
            if ($rt == true) {
                $url = UrlHelper::route('customer/account');
                $this->app->redirect($url);
                $this->app->close();

                return true;
            }
        }

        return false;
    }

    /**
     * Load a specific parameter.
     *
     * @param string $name
     * @param mixed $default
     *
     * @return mixed
     */
    private function getParam($name, $default = null)
    {
        return $this->params->get($name, $default);
    }

    /**
     * Redirect a specific URL.
     *
     * @param string $name
     * @param string $value
     * @param string $redirect
     */
    private function doRedirect($name = '', $value = '', $redirect = null)
    {
        if ($this->input->getCmd($name) == $value) {
            $return = base64_decode($this->input->getString('return'));

            if (!empty($return)) {
                $return = EncryptionHelper::base64_encode($return);
                $redirect .= '/referer/' . $return . '/';
            }

            header('Location: ' . UrlHelper::route($redirect));
            exit;
        }
    }

    /**
     * Load a configuration value.
     *
     * @param string $name
     *
     * @return string|null
     */
    private function loadConfig($name)
    {
        return ConfigModel::load($name);
    }

    /**
     * Simple check to see if MageBridge exists.
     *
     * @return bool
     */
    private function isEnabled()
    {
        // Check if the MageBridge class exists (PSR-4 autoloading handles loading)
        if (class_exists('MageBridge\Component\MageBridge\Site\Model\BridgeModel')) {
            return true;
        }

        return false;
    }

    /**
     * Method to override existing classes with MageBridge customized classes.
     *
     * @return bool
     */
    protected function replaceClasses()
    {
        if ($this->params->get('override_core', 1) == 0) {
            return false;
        }

        if ($this->app->isClient('site') == false) {
            return false;
        }

        $overrides = [
            'JHtmlBehavior' => [
                'original' => PathHelper::getLibrariesPath() . '/cms/html/behavior.php',
                'override' => dirname(__DIR__, 2) . '/overrides/html/behavior.php',
            ],
        ];

        foreach ($overrides as $originalClass => $override) {
            if (file_exists($override['original']) == false) {
                continue;
            }

            if (file_exists($override['override']) == false) {
                continue;
            }

            $originalContent = file_get_contents($override['original']);

            if (empty($originalContent)) {
                continue;
            }

            $originalContent = str_replace('<?php', "namespace Joomla;", $originalContent);
            $originalContent = preg_replace('/J([a-zA-Z0-9]+)::/', "\\J$1::", $originalContent);
            eval($originalContent);

            if (class_exists('\Joomla\\' . $originalClass) == false) {
                continue;
            }

            require_once $override['override'];
        }

        return true;
    }
}
