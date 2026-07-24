<?php

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class Uptactics_VirtualTerminal_OrderCreateTest extends AbstractUptacticsTestCase
{
    private function makeOrderCreateWithProduct(): Uptactics_VirtualTerminal_Model_Order_Create
    {
        $product = $this->getMockBuilder('Mage_Catalog_Model_Product')
            ->disableOriginalConstructor()
            ->setMethods(['setPrice', 'setFinalPrice', 'getId'])
            ->getMock();
        $product->method('setPrice')->willReturnSelf();
        $product->method('setFinalPrice')->willReturnSelf();
        $product->method('getId')->willReturn(1);

        $model = $this->getMockBuilder('Uptactics_VirtualTerminal_Model_Order_Create')
            ->setMethods(['loadPlaceholderProduct'])
            ->getMock();
        $model->method('loadPlaceholderProduct')->willReturn($product);

        return $model;
    }

    private function makeQuoteWithItem(): array
    {
        $item = new Varien_Object();

        $billing = new Varien_Object();
        $quote = $this->getMockBuilder('Mage_Sales_Model_Quote')
            ->disableOriginalConstructor()
            ->setMethods(['addProduct', 'getAllItems', 'collectTotals', 'setTotalsCollectedFlag', 'getGrandTotal', 'setSubtotal', 'setBaseSubtotal', 'setGrandTotal', 'setBaseGrandTotal', 'getBillingAddress', 'removeItem'])
            ->getMock();
        $quote->method('addProduct')->willReturn($item);
        $quote->method('getAllItems')->willReturn([]);
        $quote->method('collectTotals')->willReturnSelf();
        $quote->method('setTotalsCollectedFlag')->willReturnSelf();
        $quote->method('getGrandTotal')->willReturn(0.0);
        $quote->method('setSubtotal')->willReturnSelf();
        $quote->method('setBaseSubtotal')->willReturnSelf();
        $quote->method('setGrandTotal')->willReturnSelf();
        $quote->method('setBaseGrandTotal')->willReturnSelf();
        $quote->method('getBillingAddress')->willReturn($billing);

        return [$quote, $item];
    }

    protected function tearDown(): void
    {
        Mage::unregister('uptactics_virtualterminal_active');
    }

    /**
     * @test
     */
    public function it_injects_MANUAL_PAYMENT_quote_item_with_custom_price_equal_to_the_amount_argument()
    {
        [$quote, $item] = $this->makeQuoteWithItem();
        $model = $this->makeOrderCreateWithProduct();

        $model->injectPlaceholder($quote, 99.99);

        $this->assertEquals(99.99, $item->getData('custom_price'));
    }

    /**
     * @test
     */
    public function it_sets_quote_item_qty_to_1_for_the_placeholder_line()
    {
        [$quote, $item] = $this->makeQuoteWithItem();
        $model = $this->makeOrderCreateWithProduct();

        $model->injectPlaceholder($quote, 50.00);

        $this->assertEquals(1, $item->getData('qty'));
    }

    /**
     * @test
     */
    public function it_marks_the_placeholder_item_with_no_discount_1_so_promotions_do_not_touch_it()
    {
        [$quote, $item] = $this->makeQuoteWithItem();
        $model = $this->makeOrderCreateWithProduct();

        $model->injectPlaceholder($quote, 25.00);

        $this->assertEquals(1, $item->getData('no_discount'));
    }

    /**
     * @test
     */
    public function it_registers_uptactics_virtualterminal_active_flag_in_Mage_registry_when_injecting()
    {
        [$quote, $item] = $this->makeQuoteWithItem();
        $model = $this->makeOrderCreateWithProduct();

        $model->injectPlaceholder($quote, 10.00);

        $this->assertTrue((bool) Mage::registry('uptactics_virtualterminal_active'));
    }
}
