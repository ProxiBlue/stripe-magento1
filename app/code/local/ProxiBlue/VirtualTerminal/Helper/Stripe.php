<?php

class ProxiBlue_VirtualTerminal_Helper_Stripe extends Stripe_Payments_Helper_Data
{
    public function getMetadataFor($order)
    {
        $metadata = parent::getMetadataFor($order);

        $invoice = Mage::registry('proxiblue_virtualterminal_invoice_number');
        if (empty($invoice) && $order) {
            $invoice = $order->getData('vt_invoice_number');
        }

        if (!empty($invoice)) {
            $metadata['Invoice #'] = (string) $invoice;
        }

        return $metadata;
    }
}
