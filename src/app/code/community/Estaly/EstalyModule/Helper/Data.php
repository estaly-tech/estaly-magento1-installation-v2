<?php

class Estaly_EstalyModule_Helper_Data extends Mage_Core_Helper_Abstract
{
    public function getApiBaseUrl()
    {
        return Mage::getStoreConfig('estalymodule/settings/estalyApiUrl');
    }

    public function getApiKey($websiteId)
    {
        return Mage::getStoreConfig('estalymodule/settings/websites/website_' . $websiteId . '/estalyApiKey');
    }

    public function getPublicApiKey($websiteId)
    {
        return Mage::getStoreConfig('estalymodule/settings/websites/website_' . $websiteId . '/estalyPublicApiKey');
    }

    public function getStoreId($websiteId)
    {
        return Mage::getStoreConfig('estalymodule/settings/websites/website_' . $websiteId . '/estalyStoreId');
    }
}
