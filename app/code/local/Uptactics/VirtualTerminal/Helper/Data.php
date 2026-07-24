<?php

class Uptactics_VirtualTerminal_Helper_Data extends Mage_Core_Helper_Abstract
{
    const PLACEHOLDER_SKU = 'MANUAL_PAYMENT';

    public function loadPlaceholderProduct()
    {
        $result = Mage::getModel('catalog/product')->loadByAttribute('sku', self::PLACEHOLDER_SKU);
        if ($result && $result->getId()) {
            return $result;
        }
        return null;
    }

    public function ensurePlaceholderProduct()
    {
        $existing = $this->loadPlaceholderProduct();
        if ($existing) {
            return $existing;
        }

        $product = Mage::getModel('catalog/product')
            ->setAttributeSetId(4)
            ->setTypeId('virtual')
            ->setWebsiteIds([Mage::app()->getStore()->getWebsiteId()])
            ->setName('Manual Payment')
            ->setSku(self::PLACEHOLDER_SKU)
            ->setPrice(0)
            ->setDescription('Virtual Terminal manual payment placeholder')
            ->setShortDescription('Manual Payment')
            ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE)
            ->setTaxClassId(0)
            ->setStockData([
                'use_config_manage_stock' => 0,
                'manage_stock'            => 0,
                'is_in_stock'             => 1,
            ]);

        $product->save();

        return $product;
    }

    public function getFrontendWebsiteId(): int
    {
        return (int) Mage::app()->getDefaultStoreView()->getWebsiteId();
    }

    public function getOrCreateCustomer(string $firstname, string $lastname, string $email): Mage_Customer_Model_Customer
    {
        $websiteId = $this->getFrontendWebsiteId();

        $customer = Mage::getModel('customer/customer')
            ->setWebsiteId($websiteId)
            ->loadByEmail($email);

        if ($customer->getId()) {
            return $customer;
        }

        $customer = Mage::getModel('customer/customer');
        $customer->setWebsiteId($websiteId)
            ->setStoreId(Mage::app()->getStore()->getId())
            ->setFirstname($firstname)
            ->setLastname($lastname)
            ->setEmail($email)
            ->setGroupId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID + 1)
            ->setForceConfirmed(true)
            ->setPassword(Mage::helper('core')->getRandomString(16));

        $customer->save();

        return $customer;
    }
}
