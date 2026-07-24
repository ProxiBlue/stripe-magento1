<?php

class ProxiBlue_VirtualTerminal_Block_Adminhtml_Header extends Mage_Adminhtml_Block_Sales_Order_Create_Header
{
    protected function _toHtml()
    {
        if ($this->getRequest()->getControllerName() !== 'payments') {
            return parent::_toHtml();
        }

        $customerId = $this->getCustomerId();
        if ($customerId) {
            $out = Mage::helper('proxiblue_virtualterminal')->__(
                'Create Payment for %s',
                $this->escapeHtml($this->getCustomer()->getName())
            );
        } else {
            $out = Mage::helper('proxiblue_virtualterminal')->__('Create Payment');
        }

        return '<h3 class="icon-head head-sales-order">' . $out . '</h3>';
    }
}
