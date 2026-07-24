<?php

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class Uptactics_VirtualTerminal_ObserverTest extends AbstractUptacticsTestCase
{
    protected function setUp(): void
    {
        Mage::unregister('uptactics_virtualterminal_active');
    }

    protected function tearDown(): void
    {
        Mage::unregister('uptactics_virtualterminal_active');
    }

    private function makeOrderObserver(object $order): Varien_Event_Observer
    {
        $event = new Varien_Object(['order' => $order]);
        $observer = new Varien_Event_Observer();
        $observer->setEvent($event);

        return $observer;
    }

    private function makeOrderMock(array $methods = []): Mage_Sales_Model_Order
    {
        return $this->getMockBuilder('Mage_Sales_Model_Order')
            ->disableOriginalConstructor()
            ->setMethods(array_merge(['addStatusHistoryComment'], $methods))
            ->getMock();
    }

    /**
     * @test
     */
    public function it_sets_is_virtual_terminal_1_on_the_order_at_sales_order_place_before_when_VT_registry_flag_is_set()
    {
        Mage::register('uptactics_virtualterminal_active', true);

        $order = $this->makeOrderMock();
        $order->method('addStatusHistoryComment')->willReturnSelf();

        $observer = $this->makeOrderObserver($order);

        $model = new Uptactics_VirtualTerminal_Model_Observer();
        $model->tagOrder($observer);

        $this->assertEquals(1, $order->getData('is_virtual_terminal'));
    }

    /**
     * @test
     */
    public function it_adds_a_status_history_comment_Placed_via_Virtual_Terminal_by_username_to_the_order_at_place_time()
    {
        Mage::register('uptactics_virtualterminal_active', true);

        $order = $this->makeOrderMock();
        $order->expects($this->once())
            ->method('addStatusHistoryComment')
            ->with($this->stringContains('Placed via Virtual Terminal by'));

        $observer = $this->makeOrderObserver($order);

        $model = new Uptactics_VirtualTerminal_Model_Observer();
        $model->tagOrder($observer);
    }

    /**
     * @test
     */
    public function it_uses_the_current_admin_session_username_in_the_comment_text()
    {
        Mage::register('uptactics_virtualterminal_active', true);

        $user = new Varien_Object(['username' => 'testadmin']);
        $session = $this->getMockBuilder('Mage_Admin_Model_Session')
            ->disableOriginalConstructor()
            ->setMethods(['getUser'])
            ->getMock();
        $session->method('getUser')->willReturn($user);

        Mage::unregister('_singleton/admin/session');
        Mage::register('_singleton/admin/session', $session);

        $order = $this->makeOrderMock();
        $order->expects($this->once())
            ->method('addStatusHistoryComment')
            ->with($this->stringContains('testadmin'));

        $observer = $this->makeOrderObserver($order);

        $model = new Uptactics_VirtualTerminal_Model_Observer();
        $model->tagOrder($observer);

        Mage::unregister('_singleton/admin/session');
    }

    /**
     * @test
     */
    public function it_appends_invoice_number_to_status_history_comment_when_registered()
    {
        Mage::register('uptactics_virtualterminal_active', true);
        Mage::register('uptactics_virtualterminal_invoice_number', 'INV-TEST-42');

        $order = $this->makeOrderMock();
        $order->expects($this->once())
            ->method('addStatusHistoryComment')
            ->with($this->stringContains('Invoice # INV-TEST-42'));

        $observer = $this->makeOrderObserver($order);

        $model = new Uptactics_VirtualTerminal_Model_Observer();
        $model->tagOrder($observer);

        Mage::unregister('uptactics_virtualterminal_invoice_number');
    }

    /**
     * @test
     */
    public function it_does_not_append_invoice_marker_when_registry_empty()
    {
        Mage::register('uptactics_virtualterminal_active', true);
        Mage::unregister('uptactics_virtualterminal_invoice_number');

        $order = $this->makeOrderMock();
        $capturedComment = '';
        $order->expects($this->once())
            ->method('addStatusHistoryComment')
            ->willReturnCallback(function ($comment) use (&$capturedComment) {
                $capturedComment = $comment;
            });

        $observer = $this->makeOrderObserver($order);

        $model = new Uptactics_VirtualTerminal_Model_Observer();
        $model->tagOrder($observer);

        $this->assertStringNotContainsString('Invoice #', $capturedComment);
    }
}
