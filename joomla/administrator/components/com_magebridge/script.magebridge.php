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
use MageBridge\Component\MageBridge\Administrator\Helper\PathHelper;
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
                    return self::doUninstall();

                case 'update':
                    return self::doUpdate();
            }
        }

        /**
         * Method run when updating MageBridge.
         */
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

        public function doUpdate()
        {
            // Drop the old manifest and let Joomla rebuild its namespace map on the next request
            if (self::removeStaleManifest(JPATH_ADMINISTRATOR . '/components/com_magebridge')) {
                @unlink(JPATH_CACHE . '/autoload_psr4.php');
            }

            // Initialize important variables
            $db = Factory::getContainer()->get(DatabaseInterface::class);

            // Perform
            $sql = dirname(__FILE__) . '/administrator/components/com_magebridge/sql/install.mysql.utf8.sql';
            if (is_file($sql)) {
                $sqlcontent = file_get_contents($sql);
                $queries = $db->splitSql($sqlcontent);

                if (!empty($queries)) {
                    foreach ($queries as $query) {
                        $query = trim($query);
                        if (!empty($query)) {
                            $db->setQuery($query);
                            try {
                                $db->execute();
                            } catch (Exception $e) {
                            }
                        }
                    }
                }
            }

            // Continue with the normal installation process
            return self::doInstall();
        }

        /**
         * Method run when installing MageBridge.
         */
        public function doInstall()
        {
            // Try to include the file
            $file = 'administrator/components/com_magebridge/helpers/install.php';
            if (is_file(PathHelper::getSitePath() . '/' . $file)) {
                require_once PathHelper::getSitePath() . '/' . $file;
            } elseif (is_file(dirname(__FILE__) . '/' . $file)) {
                require_once dirname(__FILE__) . '/' . $file;
            } else {
                return true;
            }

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
         */
        public function doUninstall()
        {
            // Initialize the Joomla! installer
            $installer = Installer::getInstance();

            // Select all MageBridge modules and remove them
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = "SELECT `id`,`client_id` FROM #__modules WHERE `module` LIKE 'mod_magebridge%'";
            $db->setQuery($query);
            $rows = $db->loadObjectList();
            if (!empty($rows)) {
                foreach ($rows as $row) {
                    // @phpstan-ignore-next-line
                    $installer->uninstall('module', $row->id, $row->client_id);
                }
            }

            // Select all MageBridge plugins and remove them
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = "SELECT `id`,`client_id` FROM #__plugins WHERE `element` LIKE 'magebridge%' OR `folder` = 'magento'";
            $db->setQuery($query);
            $rows = $db->loadObjectList();
            if (!empty($rows)) {
                foreach ($rows as $row) {
                    // @phpstan-ignore-next-line
                    $installer->uninstall('plugin', $row->id, $row->client_id);
                }
            }

            // Done
            return true;
        }
    }
}
