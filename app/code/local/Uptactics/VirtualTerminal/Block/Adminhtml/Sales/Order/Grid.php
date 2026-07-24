<?php

// Extends Magemaven_OrderComment to chain rewrites rather than clobber the order-comment column.
class Uptactics_VirtualTerminal_Block_Adminhtml_Sales_Order_Grid extends Magemaven_OrderComment_Block_Adminhtml_Sales_Order_Grid
{
    protected function _prepareColumns()
    {
        parent::_prepareColumns();

        $this->addColumnAfter(
            'is_virtual_terminal',
            [
                'header'  => Mage::helper('sales')->__('Virtual Terminal'),
                'index'   => 'is_virtual_terminal',
                'type'    => 'options',
                'options' => [
                    1 => Mage::helper('sales')->__('Yes'),
                    0 => Mage::helper('sales')->__('No'),
                ],
                'width'   => '100px',
            ],
            'status'
        );

        return $this;
    }

    protected function _prepareCollection()
    {
        parent::_prepareCollection();

        $filter = $this->getParam($this->getVarNameFilter());

        if (is_array($filter) && isset($filter['is_virtual_terminal']) && $filter['is_virtual_terminal'] !== '') {
            $value = $filter['is_virtual_terminal'];
            $this->getCollection()->addFieldToFilter('is_virtual_terminal', [['eq' => $value]]);
        }

        return $this;
    }
}
