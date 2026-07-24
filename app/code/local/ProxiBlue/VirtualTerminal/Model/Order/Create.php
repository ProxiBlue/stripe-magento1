<?php

class ProxiBlue_VirtualTerminal_Model_Order_Create
{
    public function injectPlaceholder(Mage_Sales_Model_Quote $quote, float $amount): void
    {
        $product = $this->loadPlaceholderProduct();

        $sku = ProxiBlue_VirtualTerminal_Helper_Data::PLACEHOLDER_SKU;
        foreach ($quote->getAllItems() as $existing) {
            if ($existing->getSku() === $sku || $existing->getProductId() == $product->getId()) {
                $quote->removeItem($existing->getId());
            }
        }

        // Set product price BEFORE addProduct so quote item derives from it.
        $product->setPrice($amount)->setFinalPrice($amount);

        $item = $quote->addProduct($product, 1);
        if (is_string($item)) {
            Mage::throwException($item);
        }

        $item->setQty(1);
        $item->setCustomPrice($amount);
        $item->setOriginalCustomPrice($amount);
        $item->setNoDiscount(1);

        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();

        // If collectTotals didn't produce a grand_total (M1 quirks with virtual
        // products + custom_price on freshly loaded product), force it. This is
        // safe because we control the item — it's our placeholder at exactly
        // $amount * 1qty with no discounts, no tax, no shipping.
        if ((float) $quote->getGrandTotal() < $amount) {
            $quote->setSubtotal($amount)
                ->setBaseSubtotal($amount)
                ->setGrandTotal($amount)
                ->setBaseGrandTotal($amount);
            $billing = $quote->getBillingAddress();
            $billing->setSubtotal($amount)
                ->setBaseSubtotal($amount)
                ->setGrandTotal($amount)
                ->setBaseGrandTotal($amount);
            $item->setRowTotal($amount)
                ->setBaseRowTotal($amount)
                ->setPrice($amount)
                ->setBasePrice($amount)
                ->setPriceInclTax($amount)
                ->setBasePriceInclTax($amount)
                ->setRowTotalInclTax($amount)
                ->setBaseRowTotalInclTax($amount);
            // Lock the flag so subsequent collectTotals calls (in processActionData,
            // saveQuote, etc.) don't reset our forced values back to 0.
            $quote->setTotalsCollectedFlag(true);
        }


        Mage::register('proxiblue_virtualterminal_active', true, true);
    }

    public function loadPlaceholderProduct(): Mage_Catalog_Model_Product
    {
        $sku = ProxiBlue_VirtualTerminal_Helper_Data::PLACEHOLDER_SKU;

        // Two-step load: get id via lightweight loadByAttribute, then FULL load
        // so all attributes (price, tax_class_id, weight, etc) are populated.
        // loadByAttribute alone returns a partial product that leaves the quote
        // item incomplete → collectTotals silently skips → grand_total stays 0.
        $ref = Mage::getModel('catalog/product')->loadByAttribute('sku', $sku, ['entity_id']);
        if (!$ref || !$ref->getId()) {
            Mage::throwException(
                Mage::helper('proxiblue_virtualterminal')->__('Placeholder product MANUAL_PAYMENT not found. Run setup/upgrade to create it.')
            );
        }

        $product = Mage::getModel('catalog/product')->load($ref->getId());

        return $product;
    }
}
