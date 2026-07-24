<?php

require_once(Mage::getModuleDir(
    'controllers',
    'Mage_Adminhtml'
) . '/Sales/Order/CreateController.php');

class ProxiBlue_VirtualTerminal_Adminhtml_PaymentsController extends Mage_Adminhtml_Sales_Order_CreateController
{
    protected function _isAllowed(): bool
    {
        return Mage::getSingleton('admin/session')->isAllowed('admin/sales/payments/take_payment');
    }

    // Block all inherited order-creation actions not needed for VT so that
    // take_payment ACL does not implicitly grant reorder/cancel/loadBlock etc.
    public function __call(string $name, array $args): void
    {
        if (substr($name, -6) === 'Action' && !in_array($name, ['indexAction', 'saveAction', 'lookupCustomerAction'], true)) {
            $this->_forward('noRoute');
        }
    }

    public function lookupCustomerAction(): void
    {
        $email = trim((string) $this->getRequest()->getParam('email'));
        $result = ['exists' => false, 'firstname' => '', 'lastname' => '', 'saved_cards' => []];

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $customer = Mage::getModel('customer/customer')
                ->setWebsiteId(Mage::helper('proxiblue_virtualterminal')->getFrontendWebsiteId())
                ->loadByEmail($email);

            if ($customer->getId()) {
                $result = [
                    'exists'      => true,
                    'firstname'   => $customer->getFirstname(),
                    'lastname'    => $customer->getLastname(),
                    'saved_cards' => $this->_getSavedCardsForCustomer($customer),
                ];
            }
        }

        $this->getResponse()
            ->setHeader('Content-Type', 'application/json', true)
            ->setBody(json_encode($result));
    }

    protected function _getSavedCardsForCustomer($customer): array
    {
        $conn = Mage::getSingleton('core/resource')->getConnection('core_read');
        $stripeId = $conn->fetchOne(
            "SELECT stripe_id FROM stripe_customers WHERE customer_id = ? ORDER BY last_retrieved DESC LIMIT 1",
            [(int) $customer->getId()]
        );

        if (!$stripeId) {
            return [];
        }

        try {
            $cards = Mage::helper('stripe_payments')->listCards($stripeId);
        } catch (Exception $e) {
            Mage::log('VT lookup: listCards failed - ' . $e->getMessage(), Zend_Log::WARN, 'stripe_error.log', true);
            return [];
        }

        if (!is_array($cards)) {
            return [];
        }

        $out = [];
        foreach ($cards as $card) {
            $out[] = [
                'id'        => (string) $card->id,
                'brand'     => (string) $card->brand,
                'last4'     => (string) $card->last4,
                'exp_month' => (int) $card->exp_month,
                'exp_year'  => (int) $card->exp_year,
            ];
        }
        return $out;
    }

    public function indexAction(): void
    {
        $this->_title($this->__('Payments'))->_title($this->__('Take Payment'));

        $helper = Mage::helper('proxiblue_virtualterminal');
        if (!$helper->loadPlaceholderProduct()) {
            Mage::getSingleton('adminhtml/session')->addError(
                $helper->__(
                    'Virtual Terminal is not fully installed: placeholder product "%s" is missing. '
                    . 'Run "php shell/proxiblue-vt-placeholder.php --create" from the project root.',
                    ProxiBlue_VirtualTerminal_Helper_Data::PLACEHOLDER_SKU
                )
            );
        }

        $this->_initSession();
        $this->_seedQuoteForPaymentMethodRender();
        $this->loadLayout();
        $this->_setActiveMenu('payments/take_payment');
        $this->renderLayout();
    }

    // Stripe (and most payment methods) filter themselves out unless the quote
    // has a billing address + a non-zero total. Populate a stub quote at render
    // time so billing_method_form shows Stripe as an option, not just "Free".
    protected function _forceStubBillingAddress($createModel): void
    {
        $quote = $createModel->getQuote();
        $customer = $quote->getCustomer();

        $billing = $quote->getBillingAddress();
        $default = null;
        if ($customer && $customer->getId()) {
            $default = $customer->getDefaultBillingAddress();
        }

        if ($default && $default->getId()) {
            $billing->importCustomerAddress($default);
        } else {
            $name = $customer && $customer->getId()
                ? trim($customer->getFirstname() . ' ' . $customer->getLastname())
                : 'Virtual Terminal';
            $parts = explode(' ', $name, 2);
            $billing->setFirstname($parts[0] ?: 'Virtual')
                ->setLastname($parts[1] ?? 'Terminal')
                ->setStreet('Virtual Terminal Payment')
                ->setCity('N/A')
                ->setRegion('California')
                ->setRegionId(12)
                ->setPostcode('00000')
                ->setCountryId('US')
                ->setTelephone('0000000000');
        }

        $shipping = $quote->getShippingAddress();
        $shipping->setSameAsBilling(1);
        $shipping->setFirstname($billing->getFirstname())
            ->setLastname($billing->getLastname())
            ->setStreet($billing->getStreet())
            ->setCity($billing->getCity())
            ->setRegion($billing->getRegion())
            ->setRegionId($billing->getRegionId())
            ->setPostcode($billing->getPostcode())
            ->setCountryId($billing->getCountryId())
            ->setTelephone($billing->getTelephone())
            ->setCollectShippingRates(false);

        $billing->implodeStreetAddress();
        $shipping->implodeStreetAddress();
    }

    protected function _seedQuoteForPaymentMethodRender(): void
    {
        // Force default frontend store on the create-order session so a FRESH admin
        // session has a valid store context before addProduct / collectTotals runs.
        // Without this, first page render after login has store_id=null, addProduct
        // silently no-ops, quote grand_total stays 0, Stripe filters out on first
        // save attempt.
        $frontendStore = Mage::app()->getDefaultStoreView();
        if ($frontendStore && !$this->_getSession()->getStoreId()) {
            $this->_getSession()->setStoreId((int) $frontendStore->getId());
        }

        $createModel = $this->_getOrderCreateModel();
        $quote = $createModel->getQuote();

        if ($frontendStore && !$quote->getStoreId()) {
            $quote->setStoreId((int) $frontendStore->getId());
        }

        if (!$quote->getBillingAddress()->getFirstname()) {
            $quote->getBillingAddress()->addData([
                'firstname'  => 'Virtual',
                'lastname'   => 'Terminal',
                'street'     => 'Virtual Terminal Payment',
                'city'       => 'N/A',
                'region'     => 'California',
                'region_id'  => 12,
                'postcode'   => '00000',
                'country_id' => 'US',
                'telephone'  => '0000000000',
            ]);
        }

        // Add a placeholder item so the quote total > 0 and Stripe's isAvailable passes.
        // This is display-only; the real amount is set at save time from vt_amount.
        if (!$quote->hasItems()) {
            $product = Mage::getModel('catalog/product')
                ->loadByAttribute('sku', ProxiBlue_VirtualTerminal_Helper_Data::PLACEHOLDER_SKU);
            if ($product && $product->getId()) {
                $item = $quote->addProduct($product);
                if ($item instanceof Mage_Sales_Model_Quote_Item) {
                    $item->setCustomPrice(1.00)->setOriginalCustomPrice(1.00)->setQty(1);
                }
            }
        }

        $quote->getShippingAddress()->setCollectShippingRates(false);
        $quote->collectTotals();
    }

    public function saveAction(): void
    {
        $isAjax = $this->getRequest()->isXmlHttpRequest();

        $amount = $this->_validateAmount();
        $customerData = $this->_validateCustomerData();

        if ($amount === null || $customerData === null) {
            $this->_respondSave($isAjax, false, $this->_firstSessionError(), null);
            return;
        }

        $paymentMethod = $this->_getPaymentMethod();

        if ($paymentMethod !== 'stripe_payments') {
            $msg = Mage::helper('proxiblue_virtualterminal')->__('Virtual Terminal only supports Stripe Payments. Please select Stripe as the payment method.');
            Mage::getSingleton('adminhtml/session')->addError($msg);
            $this->_respondSave($isAjax, false, $msg, null);
            return;
        }

        Mage::register('proxiblue_virtualterminal_active', true, true);

        $invoiceNumber = trim((string) $this->getRequest()->getParam('vt_invoice_number'));
        if ($invoiceNumber !== '') {
            Mage::register('proxiblue_virtualterminal_invoice_number', $invoiceNumber, true);
        }

        $this->_resolveCustomer($customerData);

        $order = $this->_performSave($amount);

        if (!$order || !$order->getId()) {
            $this->_respondSave($isAjax, false, $this->_firstSessionError(), null);
            return;
        }

        $sendConfirmation = $this->getRequest()->getParam('send_confirmation');

        if ($sendConfirmation) {
            $order->sendNewOrderEmail();
        } else {
            $order->setCanSendNewEmailFlag(false);
        }

        $this->_respondSave($isAjax, true, null, (int) $order->getId());
    }

    protected function _respondSave(bool $isAjax, bool $success, ?string $errorMessage, ?int $orderId): void
    {
        if (!$isAjax) {
            if ($success) {
                $this->_redirect('*/sales_order/view', ['order_id' => $orderId]);
            } else {
                $this->_redirect('*/*/');
            }
            return;
        }

        $payload = $success
            ? ['success' => true, 'redirect' => $this->getUrl('*/sales_order/view', ['order_id' => $orderId])]
            : ['success' => false, 'error' => $errorMessage ?: Mage::helper('proxiblue_virtualterminal')->__('Payment could not be completed. Please try again.')];

        $this->getResponse()
            ->setHeader('Content-Type', 'application/json', true)
            ->setBody(json_encode($payload));
    }

    protected function _firstSessionError(): ?string
    {
        $session = Mage::getSingleton('adminhtml/session');
        $messages = $session->getMessages(true)->getErrors();
        if (empty($messages)) {
            return null;
        }
        $first = reset($messages);
        return $first ? (string) $first->getText() : null;
    }

    protected function _resolveCustomer(array $customerData): void
    {
        $customer = Mage::helper('proxiblue_virtualterminal')->getOrCreateCustomer(
            $customerData['firstname'],
            $customerData['lastname'],
            $customerData['email']
        );

        $this->_getSession()->setCustomerId((int) $customer->getId());
        $this->_getOrderCreateModel()->getQuote()->setCustomer($customer);
    }

    protected function _validateCustomerData(): ?array
    {
        $firstname = trim((string) $this->getRequest()->getParam('vt_firstname'));
        $lastname = trim((string) $this->getRequest()->getParam('vt_lastname'));
        $email = trim((string) $this->getRequest()->getParam('vt_email'));

        if ($firstname === '' || $lastname === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Mage::getSingleton('adminhtml/session')->addError(
                Mage::helper('proxiblue_virtualterminal')->__('First name, last name, and a valid email are required.')
            );

            return null;
        }

        return ['firstname' => $firstname, 'lastname' => $lastname, 'email' => $email];
    }

    protected function _validateAmount(): ?float
    {
        $raw = $this->getRequest()->getParam('vt_amount');

        if ($raw === null || $raw === '' || !preg_match('/^\d{1,9}(\.\d{1,2})?$/', (string) $raw) || (float) $raw <= 0) {
            Mage::getSingleton('adminhtml/session')->addError(
                Mage::helper('proxiblue_virtualterminal')->__('Please enter a valid payment amount greater than zero.')
            );

            return null;
        }

        return round((float) $raw, 2);
    }

    protected function _getPaymentMethod(): string
    {
        $paymentPost = $this->getRequest()->getPost('payment');

        if (is_array($paymentPost) && isset($paymentPost['method'])) {
            return (string) $paymentPost['method'];
        }

        return (string) $this->_getOrderCreateModel()->getQuote()->getPayment()->getMethod();
    }

    protected function _getVtOrderCreate(): ProxiBlue_VirtualTerminal_Model_Order_Create
    {
        return Mage::getModel('proxiblue_virtualterminal/order_create');
    }

    protected function _performSave(float $amount): ?Mage_Sales_Model_Order
    {
        try {
            // MOTO exemption skipped for test account (not gated by Stripe).
            // For production, ensure Stripe support has enabled MOTO on the account,
            // then set: Mage::app()->getStore()->setConfig('payment/stripe_payments/moto_exemptions', 1);

            $createModel = $this->_getOrderCreateModel();
            $vtOrderCreate = $this->_getVtOrderCreate();
            $vtOrderCreate->injectPlaceholder($createModel->getQuote(), $amount);

            $this->_processActionData('save');

            $paymentData = $this->getRequest()->getPost('payment');

            if ($paymentData) {
                $paymentData['checks'] = Mage_Payment_Model_Method_Abstract::CHECK_USE_INTERNAL
                    | Mage_Payment_Model_Method_Abstract::CHECK_USE_FOR_COUNTRY
                    | Mage_Payment_Model_Method_Abstract::CHECK_USE_FOR_CURRENCY
                    | Mage_Payment_Model_Method_Abstract::CHECK_ORDER_TOTAL_MIN_MAX
                    | Mage_Payment_Model_Method_Abstract::CHECK_ZERO_TOTAL;
                $createModel->setPaymentData($paymentData);
                $createModel->getQuote()->getPayment()->addData($paymentData);
            }

            $this->_forceStubBillingAddress($createModel);
            $order = $createModel
                ->setIsValidate(true)
                ->importPostData($this->getRequest()->getPost('order'))
                ->createOrder();

            $this->_getSession()->clear();
            Mage::getSingleton('adminhtml/session')->addSuccess(
                Mage::helper('proxiblue_virtualterminal')->__('The payment has been processed and the order has been created.')
            );

            return $order;
        } catch (Mage_Payment_Model_Info_Exception $e) {
            Mage::log('VT Payment_Info exception: ' . $e->getMessage(), null, 'vt_debug.log', true);
            $this->_getOrderCreateModel()->saveQuote();
            $message = $e->getMessage();

            if (!empty($message)) {
                Mage::getSingleton('adminhtml/session')->addError($message);
            }

            return null;
        } catch (Mage_Core_Exception $e) {
            $sessionErrors = $this->_getSession()->getMessages(true)->getErrors();
            $errList = [];
            foreach ($sessionErrors as $err) {
                $errList[] = $err->getText();
            }
            Mage::log('VT Mage_Core_Exception: [' . $e->getMessage() . '] session errors: ' . implode(' | ', $errList), null, 'vt_debug.log', true);
            foreach ($errList as $errMsg) {
                Mage::getSingleton('adminhtml/session')->addError($errMsg);
            }
            $message = $e->getMessage();

            if (!empty($message)) {
                Mage::getSingleton('adminhtml/session')->addError($message);
            }

            return null;
        } catch (Exception $e) {
            Mage::log('VT saveAction generic exception: ' . $e->getMessage() . "\n" . $e->getTraceAsString(), null, 'vt_debug.log', true);
            Mage::getSingleton('adminhtml/session')->addException(
                $e,
                Mage::helper('proxiblue_virtualterminal')->__('Order saving error: %s', $e->getMessage())
            );

            return null;
        }
    }
}
