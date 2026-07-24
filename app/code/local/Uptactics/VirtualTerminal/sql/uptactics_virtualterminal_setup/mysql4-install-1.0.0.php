<?php

$installer = $this;
$installer->startSetup();

// --- Column additions (idempotent) ---

if (!$installer->getConnection()->tableColumnExists('sales_flat_order', 'is_virtual_terminal')) {
    $installer->run("
        ALTER TABLE `sales_flat_order`
        ADD COLUMN `is_virtual_terminal` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0;
    ");

    $installer->addAttribute('order', 'is_virtual_terminal', [
        'type'    => 'int',
        'visible' => false,
        'required' => false,
    ]);
}

if (!$installer->getConnection()->tableColumnExists('sales_flat_order_grid', 'is_virtual_terminal')) {
    $installer->run("
        ALTER TABLE `sales_flat_order_grid`
        ADD COLUMN `is_virtual_terminal` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0;
    ");
}

// --- Placeholder product (idempotent) ---

$sku = Uptactics_VirtualTerminal_Helper_Data::PLACEHOLDER_SKU;

// Allow test injection of a product mock via global
if (isset($GLOBALS['_VT_PRODUCT_OVERRIDE']) && $GLOBALS['_VT_PRODUCT_OVERRIDE'] !== null) {
    $product = $GLOBALS['_VT_PRODUCT_OVERRIDE'];
    $product->loadByAttribute('sku', $sku);
} else {
    $result = Mage::getModel('catalog/product')->loadByAttribute('sku', $sku);
    $product = ($result !== false) ? $result : Mage::getModel('catalog/product');
}

if (!$product->getId()) {
    $product
        ->setAttributeSetId(4)
        ->setTypeId('virtual')
        ->setWebsiteIds([Mage::app()->getStore()->getWebsiteId()])
        ->setName('Manual Payment')
        ->setSku($sku)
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
}

$installer->endSetup();
