<?php

class Uptactics_VirtualTerminal_Model_Observer
{
    public function tagOrder(Varien_Event_Observer $observer): void
    {
        if (!Mage::registry('uptactics_virtualterminal_active')) {
            return;
        }

        $order = $observer->getEvent()->getOrder();

        if (!$order) {
            return;
        }

        $order->setData('is_virtual_terminal', 1);

        $username = '';
        $adminSession = Mage::getSingleton('admin/session');

        if ($adminSession && $adminSession->getUser()) {
            $username = $adminSession->getUser()->getUsername();
        }

        $comment = 'Placed via Virtual Terminal by ' . $username;

        $invoiceNumber = Mage::registry('uptactics_virtualterminal_invoice_number');
        if (!empty($invoiceNumber)) {
            $comment .= ' — Invoice # ' . $invoiceNumber;
        }

        $order->addStatusHistoryComment($comment);
    }

    public function autoFillAddresses(Varien_Event_Observer $observer): void
    {
        if (!$this->_isVirtualTerminalRequest()) {
            return;
        }

        $createModel = $observer->getEvent()->getOrderCreateModel();
        if (!$createModel) {
            return;
        }

        $quote = $createModel->getQuote();
        $customer = $quote->getCustomer();

        $this->_ensureAddress($quote->getBillingAddress(), $customer, 'billing');
        $this->_ensureAddress($quote->getShippingAddress(), $customer, 'shipping');

        $quote->getShippingAddress()->setCollectShippingRates(false);
    }

    protected function _isVirtualTerminalRequest(): bool
    {
        $request = Mage::app()->getRequest();
        return $request && $request->getControllerName() === 'payments'
            && $request->getModuleName() === 'adminhtml';
    }

    protected function _ensureAddress($quoteAddress, $customer, string $type): void
    {
        if ($quoteAddress->getFirstname() && $quoteAddress->getStreetFull()) {
            return;
        }

        $default = null;
        if ($customer && $customer->getId()) {
            $default = $type === 'shipping'
                ? $customer->getDefaultShippingAddress()
                : $customer->getDefaultBillingAddress();
        }

        if ($default && $default->getId()) {
            $quoteAddress->importCustomerAddress($default);
            return;
        }

        $stubName = $customer && $customer->getId()
            ? trim($customer->getFirstname() . ' ' . $customer->getLastname())
            : 'Virtual Terminal';

        $parts = explode(' ', $stubName, 2);
        $quoteAddress->addData([
            'firstname'  => $parts[0] ?: 'Virtual',
            'lastname'   => $parts[1] ?? 'Terminal',
            'street'     => 'Virtual Terminal Payment',
            'city'       => 'N/A',
            'region'     => 'N/A',
            'region_id'  => 0,
            'postcode'   => '00000',
            'country_id' => 'US',
            'telephone'  => '0000000000',
        ]);
    }
}
