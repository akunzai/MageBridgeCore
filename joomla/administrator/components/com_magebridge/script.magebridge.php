<?php

/**
 * Joomla! component MageBridge.
 *
 * @author Yireo (info@yireo.com)
 * @copyright Copyright 2016
 * @license GNU Public License
 *
 * @link https://www.yireo.com
 */

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Version;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;

// Check to ensure this file is included in Joomla!
defined('_JEXEC') or die();

/**
 * Class run when installing/upgrading/removing MageBridge.
 */
if (class_exists('com_magebridgeInstallerScript') == false) {
    class com_magebridgeInstallerScript
    {
        /**
         * Postflight method.
         */
        public function postflight($action, $installer)
        {
            switch ($action) {
                case 'install':
                    return self::doInstall();

                case 'uninstall':
                    return self::doUninstall($installer);

                case 'update':
                    return self::doUpdate();
            }
        }

        /**
         * Remove a manifest left by a release that predates the namespaced component.
         *
         * Joomla builds its namespace map from <name>.xml and only falls back to com_<name>.xml. An old
         * magebridge.xml without a namespace therefore hides the current manifest, and the component classes
         * cannot be autoloaded.
         */
        public static function removeStaleManifest(string $componentDir): bool
        {
            $legacy = $componentDir . '/magebridge.xml';

            if (!is_file($legacy) || !is_file($componentDir . '/com_magebridge.xml')) {
                return false;
            }

            $xml = @simplexml_load_file($legacy);

            if ($xml !== false && (string) $xml->namespace !== '') {
                return false;
            }

            return @unlink($legacy);
        }

        /**
         * Method run when updating MageBridge.
         *
         * The component classes may not be autoloadable here, so this script must not use them.
         */
        public function doUpdate()
        {
            // Drop the old manifest and let Joomla rebuild its namespace map
            if (self::removeStaleManifest(JPATH_ADMINISTRATOR . '/components/com_magebridge')) {
                @unlink(JPATH_CACHE . '/autoload_psr4.php');
            }

            // Continue with the normal installation process
            return self::doInstall();
        }

        /**
         * Method run when installing MageBridge.
         */
        public function doInstall()
        {
            // Check for PHP version
            if (version_compare(PHP_VERSION, '5.4.0', '<')) {
                return false;
            }

            // Check for Joomla version
            $jversion = new Version();
            if (version_compare($jversion->getShortVersion(), '4.0.0', '<')) {
                return false;
            }

            // Done
            return true;
        }

        /**
         * Method run when uninstalling MageBridge.
         *
         * Removing only the component also removes the modules and plugins that depend on it. When the whole
         * package is removed, Joomla removes them itself.
         */
        public function doUninstall($adapter)
        {
            if ($adapter->getParent()->isPackageUninstall()) {
                return true;
            }

            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $db->setQuery(
                "SELECT `extension_id`, `type` FROM `#__extensions`"
                . " WHERE (`type` = 'module' AND `element` LIKE 'mod\\_magebridge%')"
                . " OR (`type` = 'plugin' AND `element` LIKE 'magebridge%')"
                . " OR (`type` = 'plugin' AND `folder` = 'magebridgestore' AND `element` IN ('falang', 'joomla'))"
            );

            $result = true;

            foreach ($db->loadObjectList() as $row) {
                // The installer keeps per-extension state, so each removal needs its own instance
                $installer = new Installer();
                $installer->setDatabase($db);
                $result = $installer->uninstall($row->type, (int) $row->extension_id) && $result;
            }

            return $result;
        }
    }
}
