<?php

class Estaly_EstalyModule_Model_Observer
{
    const LOG_FILE = 'estaly.log';
    const API_TIMEOUT = 3; // seconds

    private function helper()
    {
        return Mage::helper('estalymodule');
    }

    /**
     * Sends a JSON payload to the Estaly API via POST.
     * Returns true on success, false on failure.
     */
    private function callApi($url, $apiKey, array $payload)
    {
        if (empty($url) || empty($apiKey)) {
            Mage::log('Estaly: missing API URL or API key, skipping API call.', Zend_Log::WARN, self::LOG_FILE);
            return false;
        }

        $headers = [
            'Authorization: ' . $apiKey,
            'Content-Type: application/json',
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::API_TIMEOUT);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlError) {
            Mage::log('Estaly: cURL error for ' . $url . ' — ' . $curlError, Zend_Log::ERR, self::LOG_FILE);
            return false;
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            Mage::log(
                'Estaly: unexpected HTTP ' . $httpCode . ' for ' . $url . ' — response: ' . $response,
                Zend_Log::ERR,
                self::LOG_FILE
            );
            return false;
        }

        return true;
    }

    public function sendOrderData(Varien_Event_Observer $observer)
    {
        $order = $observer->getEvent()->getOrder();

        if ($order->getStatus() !== 'complete') {
            return $this;
        }

        $websiteId = $order->getStore()->getWebsiteId();
        $storeId   = $this->helper()->getStoreId($websiteId);
        $apiKey    = $this->helper()->getApiKey($websiteId);
        $baseUrl   = $this->helper()->getApiBaseUrl();

        if (empty($baseUrl) || empty($apiKey) || empty($storeId)) {
            Mage::log(
                'Estaly: incomplete configuration for website ' . $websiteId . ', skipping order sync.',
                Zend_Log::WARN,
                self::LOG_FILE
            );
            return $this;
        }

        $billingAddress = $order->getBillingAddress();
        $orderData = [
            'source' => 'magento1',
            'status' => $order->getStatus(),
            'order'  => [
                'reference_id' => $order->getIncrementId(),
                'customer'     => [
                    'first_name' => $billingAddress->getFirstname(),
                    'last_name'  => $billingAddress->getLastname(),
                    'email'      => $order->getCustomerEmail(),
                ],
                'address'    => [
                    'city'    => $billingAddress->getCity(),
                    'country' => $billingAddress->getCountry(),
                    'zip_code' => $billingAddress->getPostcode(),
                    'address1' => $billingAddress->getStreetFull(),
                    'phone'   => $billingAddress->getTelephone(),
                ],
                'line_items' => [],
            ],
        ];

        foreach ($order->getAllItems() as $item) {
            if ($item->getParentItem()) {
                continue; // skip children of configurable products
            }

            $product = Mage::getModel('catalog/product')->load($item->getProductId());

            if ($item->getProductType() === 'configurable') {
                $children = $item->getChildrenItems();
                if (!empty($children)) {
                    $product = Mage::getModel('catalog/product')->load($children[0]->getProductId());
                }
            }

            $options = $item->getProductOptions();
            $orderData['order']['line_items'][] = [
                'product_id' => $product->getId(),
                'sku'        => $product->getSku(),
                'name'       => $item->getName(),
                'price'      => $item->getPrice(),
                'quantity'   => $item->getQtyOrdered(),
                'options'    => isset($options['options']) ? $options['options'] : [],
            ];
        }

        $url = rtrim($baseUrl, '/') . '/api/v1/store/' . $storeId . '/orders';
        $this->callApi($url, $apiKey, $orderData);

        return $this;
    }

    public function sendProductData(Varien_Event_Observer $observer)
    {
        $product = $observer->getEvent()->getProduct();
        $baseUrl = $this->helper()->getApiBaseUrl();

        if (empty($baseUrl)) {
            Mage::log('Estaly: API URL not configured, skipping product sync.', Zend_Log::WARN, self::LOG_FILE);
            return $this;
        }

        $productData = [
            'source'      => 'magento1',
            'id'          => $product->getId(),
            'name'        => $product->getName(),
            'sku'         => $product->getSku(),
            'price'       => $product->getPrice(),
            'type'        => $product->getTypeId(),
            'image_url'   => $product->getImageUrl(),
            'description' => $product->getDescription(),
            'status'      => $product->getStatus(),
        ];

        foreach ($product->getWebsiteIds() as $websiteId) {
            $storeId = $this->helper()->getStoreId($websiteId);
            $apiKey  = $this->helper()->getApiKey($websiteId);

            if (empty($apiKey) || empty($storeId)) {
                Mage::log(
                    'Estaly: incomplete configuration for website ' . $websiteId . ', skipping product sync.',
                    Zend_Log::WARN,
                    self::LOG_FILE
                );
                continue;
            }

            $url = rtrim($baseUrl, '/') . '/api/v1/store/' . $storeId . '/products';
            $this->callApi($url, $apiKey, $productData);
        }

        return $this;
    }
}
