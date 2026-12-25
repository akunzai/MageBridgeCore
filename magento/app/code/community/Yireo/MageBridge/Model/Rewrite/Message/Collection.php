<?php

/**
 * MageBridge.
 *
 * @author Yireo
 * @copyright Copyright 2016
 * @license Open Source License
 *
 * @link https://www.yireo.com
 */

/*
 * Class containing messages from sessions
 */
class Yireo_MageBridge_Model_Rewrite_Message_Collection extends Mage_Core_Model_Message_Collection
{
    /**
     * Adding new message to collection.
     *
     * @return Mage_Core_Model_Message_Collection
     */
    public function addMessage(Mage_Core_Model_Message_Abstract $message)
    {
        // Only do this for MB, not Magento standalone
        /** @var Yireo_MageBridge_Model_Core $core */
        $core = Mage::getSingleton('magebridge/core');
        if ($core->getMetaData('enable_messages') == 1) {
            $text = base64_encode($message->getCode());
            switch ($message->getType()) {
                case 'error':
                    header('X-MageBridge-Error: '.$text, false);
                    break;
                case 'warning':
                    header('X-MageBridge-Warning: '.$text, false);
                    break;
                case 'success':
                case 'notice':
                default:
                    header('X-MageBridge-Notice: '.$text, false);
                    break;
            }
        }

        // Perform the parent action
        return parent::addMessage($message);
    }

    /**
     * Retrieve messages collection.
     *
     * @return array
     */
    public function getItems($type = null)
    {
        /** @var Yireo_MageBridge_Model_Core $core */
        $core = Mage::getSingleton('magebridge/core');
        if ($core->getMetaData('enable_messages') == 1) {
            if ($type) {
                return [];
            }
        }
        return parent::getItems($type);
    }
}
