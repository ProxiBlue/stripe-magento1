<?php

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class Uptactics_VirtualTerminal_PaymentsControllerTest extends AbstractUptacticsTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once Mage::getModuleDir('controllers', 'Uptactics_VirtualTerminal') . '/Adminhtml/PaymentsController.php';
    }

    private function makeSession(bool $allowed): object
    {
        $session = $this->getMockBuilder('Mage_Admin_Model_Session')
            ->disableOriginalConstructor()
            ->setMethods(['isAllowed'])
            ->getMock();

        $session->method('isAllowed')->willReturn($allowed);

        return $session;
    }

    protected function tearDown(): void
    {
        Mage::unregister('_singleton/admin/session');
        Mage::unregister('_singleton/adminhtml/session');
        Mage::unregister('uptactics_virtualterminal_active');
    }

    private function makeControllerMock(array $request_params, array $methods_to_mock): object
    {
        $request = $this->getMockBuilder('Mage_Core_Controller_Request_Http')
            ->disableOriginalConstructor()
            ->setMethods(['getParam', 'getPost'])
            ->getMock();

        $request->method('getParam')->willReturnCallback(function ($key, $default = null) use ($request_params) {
            return array_key_exists($key, $request_params) ? $request_params[$key] : $default;
        });

        $postData = $request_params['__post'] ?? [];
        $request->method('getPost')->willReturnCallback(function ($key = null, $default = null) use ($postData) {
            if ($key === null) {
                return $postData;
            }

            return $postData[$key] ?? $default;
        });

        $response = $this->getMockBuilder('Mage_Core_Controller_Response_Http')
            ->disableOriginalConstructor()
            ->getMock();

        Mage::unregister('_singleton/admin/session');
        Mage::register('_singleton/admin/session', $this->makeSession(true));

        return $this->getMockBuilder('Uptactics_VirtualTerminal_Adminhtml_PaymentsController')
            ->setConstructorArgs([$request, $response])
            ->setMethods($methods_to_mock)
            ->getMock();
    }

    private function callProtected(object $object, string $method, array $args = [])
    {
        $reflection = new ReflectionClass($object);
        $m = $reflection->getMethod($method);
        $m->setAccessible(true);

        return $m->invokeArgs($object, $args);
    }

    /**
     * @test
     */
    public function it_defines_isAllowed_returning_true_when_user_has_admin_sales_payments_take_payment_ACL_grant()
    {
        $session = $this->makeSession(true);
        $session->expects($this->atLeastOnce())
            ->method('isAllowed')
            ->with('admin/sales/payments/take_payment')
            ->willReturn(true);

        Mage::unregister('_singleton/admin/session');
        Mage::register('_singleton/admin/session', $session);

        $request = $this->getMockBuilder('Mage_Core_Controller_Request_Http')
            ->disableOriginalConstructor()
            ->getMock();

        $response = $this->getMockBuilder('Mage_Core_Controller_Response_Http')
            ->disableOriginalConstructor()
            ->getMock();

        $controller = new Uptactics_VirtualTerminal_Adminhtml_PaymentsController($request, $response);

        $result = $this->callProtected($controller, '_isAllowed');

        $this->assertTrue($result);
    }

    /**
     * @test
     */
    public function it_returns_403_on_any_action_when_user_lacks_the_ACL_grant()
    {
        $session = $this->getMockBuilder('Mage_Admin_Model_Session')
            ->disableOriginalConstructor()
            ->setMethods(['isAllowed'])
            ->getMock();

        $session->expects($this->atLeastOnce())
            ->method('isAllowed')
            ->with('admin/sales/payments/take_payment')
            ->willReturn(false);

        Mage::unregister('_singleton/admin/session');
        Mage::register('_singleton/admin/session', $session);

        $request = $this->getMockBuilder('Mage_Core_Controller_Request_Http')
            ->disableOriginalConstructor()
            ->getMock();

        $response = $this->getMockBuilder('Mage_Core_Controller_Response_Http')
            ->disableOriginalConstructor()
            ->getMock();

        $controller = new Uptactics_VirtualTerminal_Adminhtml_PaymentsController($request, $response);

        $result = $this->callProtected($controller, '_isAllowed');

        $this->assertFalse($result);
    }

    /**
     * @test
     */
    public function it_renders_the_stripped_VT_form_on_indexAction_and_loads_adminhtml_payments_index_layout_handle()
    {
        Mage::unregister('_singleton/admin/session');
        Mage::register('_singleton/admin/session', $this->makeSession(true));

        $request = $this->getMockBuilder('Mage_Core_Controller_Request_Http')
            ->disableOriginalConstructor()
            ->getMock();

        $response = $this->getMockBuilder('Mage_Core_Controller_Response_Http')
            ->disableOriginalConstructor()
            ->getMock();

        $controller = $this->getMockBuilder('Uptactics_VirtualTerminal_Adminhtml_PaymentsController')
            ->disableOriginalConstructor()
            ->setMethods(['loadLayout', 'renderLayout', '_setActiveMenu', '_initSession', '_title'])
            ->getMock();

        $controller->expects($this->once())->method('loadLayout')->willReturn($controller);
        $controller->expects($this->once())->method('renderLayout')->willReturn($controller);
        $controller->expects($this->once())->method('_initSession')->willReturn($controller);
        $controller->method('_setActiveMenu')->willReturn($controller);
        $controller->method('_title')->willReturn($controller);

        $controller->indexAction();
    }

    /**
     * @test
     */
    public function it_registers_uptactics_virtualterminal_active_flag_before_invoking_submitAll_in_saveAction()
    {
        Mage::unregister('uptactics_virtualterminal_active');

        $controller = $this->makeControllerMock(
            ['vt_amount' => '100.00', 'send_confirmation' => null],
            ['_validateAmount', '_validateCustomerData', '_resolveCustomer', '_performSave', '_redirect', '_getPaymentMethod']
        );

        $controller->method('_validateAmount')->willReturn(100.00);
        $controller->method('_validateCustomerData')->willReturn(['firstname' => 'T', 'lastname' => 'X', 'email' => 't@x.com']);
        $controller->method('_getPaymentMethod')->willReturn('stripe_payments');
        $controller->method('_redirect')->willReturn(null);

        $flagWasSet = false;
        $order = $this->getMockBuilder('Mage_Sales_Model_Order')
            ->disableOriginalConstructor()
            ->setMethods(['setCanSendNewEmailFlag', 'getId'])
            ->getMock();
        $order->method('setCanSendNewEmailFlag')->willReturnSelf();
        $order->method('getId')->willReturn(1);

        $controller->method('_performSave')->willReturnCallback(function () use (&$flagWasSet, $order) {
            $flagWasSet = (bool) Mage::registry('uptactics_virtualterminal_active');

            return $order;
        });

        $controller->saveAction();

        $this->assertTrue($flagWasSet, 'uptactics_virtualterminal_active must be set before _performSave is called');
    }

    /**
     * @test
     */
    public function it_reads_vt_amount_from_the_request_and_passes_it_to_Order_Create_injectPlaceholder()
    {
        $request = $this->getMockBuilder('Mage_Core_Controller_Request_Http')
            ->disableOriginalConstructor()
            ->setMethods(['getParam', 'getPost'])
            ->getMock();

        $request->method('getParam')->willReturnCallback(function ($key, $default = null) {
            $map = ['vt_amount' => '75.50', 'send_confirmation' => null];

            return array_key_exists($key, $map) ? $map[$key] : $default;
        });

        $request->method('getPost')->willReturn([]);

        $response = $this->getMockBuilder('Mage_Core_Controller_Response_Http')
            ->disableOriginalConstructor()
            ->getMock();

        Mage::unregister('_singleton/admin/session');
        Mage::register('_singleton/admin/session', $this->makeSession(true));

        $capturedAmount = null;
        $orderCreate = $this->getMockBuilder('Uptactics_VirtualTerminal_Model_Order_Create')
            ->setMethods(['injectPlaceholder'])
            ->getMock();

        $orderCreate->expects($this->once())
            ->method('injectPlaceholder')
            ->willReturnCallback(function ($quote, $amount) use (&$capturedAmount) {
                $capturedAmount = $amount;
            });

        $controller = $this->getMockBuilder('Uptactics_VirtualTerminal_Adminhtml_PaymentsController')
            ->setConstructorArgs([$request, $response])
            ->setMethods(['_validateAmount', '_validateCustomerData', '_resolveCustomer', '_getVtOrderCreate', '_getOrderCreateModel', '_redirect', '_getPaymentMethod', '_processActionData'])
            ->getMock();

        $controller->method('_validateAmount')->willReturn(75.50);
        $controller->method('_validateCustomerData')->willReturn(['firstname' => 'T', 'lastname' => 'X', 'email' => 't@x.com']);
        $controller->method('_getVtOrderCreate')->willReturn($orderCreate);
        $controller->method('_getPaymentMethod')->willReturn('stripe_payments');
        $controller->method('_redirect')->willReturn(null);
        $controller->method('_processActionData')->willReturn($controller);

        $quote = $this->getMockBuilder('Mage_Sales_Model_Quote')
            ->disableOriginalConstructor()
            ->setMethods(['getPayment'])
            ->getMock();

        $payment = new Varien_Object(['method' => 'stripe_payments']);
        $quote->method('getPayment')->willReturn($payment);

        $order = $this->getMockBuilder('Mage_Sales_Model_Order')
            ->disableOriginalConstructor()
            ->setMethods(['setCanSendNewEmailFlag', 'getId'])
            ->getMock();
        $order->method('setCanSendNewEmailFlag')->willReturnSelf();
        $order->method('getId')->willReturn(10);

        $createModel = $this->getMockBuilder('Mage_Adminhtml_Model_Sales_Order_Create')
            ->disableOriginalConstructor()
            ->setMethods(['getQuote', 'setIsValidate', 'importPostData', 'createOrder'])
            ->getMock();

        $createModel->method('getQuote')->willReturn($quote);
        $createModel->method('setIsValidate')->willReturnSelf();
        $createModel->method('importPostData')->willReturnSelf();
        $createModel->method('createOrder')->willReturn($order);

        $controller->method('_getOrderCreateModel')->willReturn($createModel);

        $controller->saveAction();

        $this->assertEquals(75.50, $capturedAmount);
    }

    /**
     * @test
     */
    public function it_rejects_saveAction_when_vt_amount_is_missing_or_non_positive_with_a_user_facing_error()
    {
        $adminhtmlSession = $this->getMockBuilder('Mage_Adminhtml_Model_Session')
            ->disableOriginalConstructor()
            ->setMethods(['addError'])
            ->getMock();

        $adminhtmlSession->expects($this->atLeastOnce())
            ->method('addError')
            ->with($this->isType('string'));

        Mage::unregister('_singleton/adminhtml/session');
        Mage::register('_singleton/adminhtml/session', $adminhtmlSession);

        $controller = $this->makeControllerMock(
            ['vt_amount' => '', 'vt_firstname' => 'A', 'vt_lastname' => 'B', 'vt_email' => 'a@b.com', 'send_confirmation' => null],
            ['_performSave', '_redirect']
        );

        $controller->expects($this->never())->method('_performSave');
        $controller->method('_redirect')->willReturn(null);

        $controller->saveAction();
    }

    /**
     * @test
     */
    public function it_suppresses_the_order_confirmation_email_when_send_confirmation_is_not_in_the_request()
    {
        $order = $this->getMockBuilder('Mage_Sales_Model_Order')
            ->disableOriginalConstructor()
            ->setMethods(['setCanSendNewEmailFlag', 'getId'])
            ->getMock();

        $order->expects($this->once())
            ->method('setCanSendNewEmailFlag')
            ->with(false);

        $order->method('getId')->willReturn(42);

        $controller = $this->makeControllerMock(
            ['vt_amount' => '50.00', 'send_confirmation' => null],
            ['_validateAmount', '_validateCustomerData', '_resolveCustomer', '_performSave', '_redirect', '_getPaymentMethod']
        );

        $controller->method('_validateAmount')->willReturn(50.00);
        $controller->method('_validateCustomerData')->willReturn(['firstname' => 'T', 'lastname' => 'X', 'email' => 't@x.com']);
        $controller->method('_getPaymentMethod')->willReturn('stripe_payments');
        $controller->method('_redirect')->willReturn(null);
        $controller->method('_performSave')->willReturn($order);

        $controller->saveAction();
    }

    /**
     * @test
     */
    public function it_sends_the_confirmation_email_when_send_confirmation_equals_1_is_in_the_request()
    {
        $order = $this->getMockBuilder('Mage_Sales_Model_Order')
            ->disableOriginalConstructor()
            ->setMethods(['setCanSendNewEmailFlag', 'sendNewOrderEmail', 'getId'])
            ->getMock();

        $order->expects($this->never())
            ->method('setCanSendNewEmailFlag')
            ->with(false);

        $order->expects($this->once())
            ->method('sendNewOrderEmail');

        $order->method('getId')->willReturn(42);

        $controller = $this->makeControllerMock(
            ['vt_amount' => '50.00', 'send_confirmation' => '1'],
            ['_validateAmount', '_validateCustomerData', '_resolveCustomer', '_performSave', '_redirect', '_getPaymentMethod']
        );

        $controller->method('_validateAmount')->willReturn(50.00);
        $controller->method('_validateCustomerData')->willReturn(['firstname' => 'T', 'lastname' => 'X', 'email' => 't@x.com']);
        $controller->method('_getPaymentMethod')->willReturn('stripe_payments');
        $controller->method('_redirect')->willReturn(null);
        $controller->method('_performSave')->willReturn($order);

        $controller->saveAction();
    }

    /**
     * @test
     */
    public function it_redirects_to_the_order_view_page_after_successful_placement()
    {
        $order = $this->getMockBuilder('Mage_Sales_Model_Order')
            ->disableOriginalConstructor()
            ->setMethods(['setCanSendNewEmailFlag', 'getId'])
            ->getMock();

        $order->method('setCanSendNewEmailFlag')->willReturnSelf();
        $order->method('getId')->willReturn(77);

        $controller = $this->makeControllerMock(
            ['vt_amount' => '99.00', 'send_confirmation' => null],
            ['_validateAmount', '_validateCustomerData', '_resolveCustomer', '_performSave', '_redirect', '_getPaymentMethod']
        );

        $controller->method('_validateAmount')->willReturn(99.00);
        $controller->method('_validateCustomerData')->willReturn(['firstname' => 'T', 'lastname' => 'X', 'email' => 't@x.com']);
        $controller->method('_getPaymentMethod')->willReturn('stripe_payments');
        $controller->method('_performSave')->willReturn($order);

        $controller->expects($this->once())
            ->method('_redirect')
            ->with('*/sales_order/view', $this->arrayHasKey('order_id'));

        $controller->saveAction();
    }

    /**
     * @test
     */
    public function it_does_not_attempt_to_charge_if_quote_payment_method_is_not_stripe_payments()
    {
        $adminhtmlSession = $this->getMockBuilder('Mage_Adminhtml_Model_Session')
            ->disableOriginalConstructor()
            ->setMethods(['addError'])
            ->getMock();

        $adminhtmlSession->expects($this->once())
            ->method('addError')
            ->with($this->isType('string'));

        Mage::unregister('_singleton/adminhtml/session');
        Mage::register('_singleton/adminhtml/session', $adminhtmlSession);

        $controller = $this->makeControllerMock(
            ['vt_amount' => '100.00', 'send_confirmation' => null, '__post' => ['payment' => ['method' => 'checkmo']]],
            ['_performSave', '_redirect', '_validateAmount', '_validateCustomerData', '_resolveCustomer', '_getPaymentMethod']
        );

        $controller->method('_validateAmount')->willReturn(100.00);
        $controller->method('_validateCustomerData')->willReturn(['firstname' => 'T', 'lastname' => 'X', 'email' => 't@x.com']);
        $controller->method('_getPaymentMethod')->willReturn('checkmo');
        $controller->expects($this->never())->method('_performSave');
        $controller->method('_redirect')->willReturn(null);

        $controller->saveAction();
    }
}
