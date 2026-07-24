<?php

class Stripe_Payments_Block_ExpressCheckout_Container extends Mage_Core_Block_Template
{
    protected $_template = 'stripe/payments/form/express_checkout/container.phtml';

    public function __construct()
    {
        parent::__construct();
        $this->stripe = Mage::getModel('stripe_payments/method');
    }

    public function isExpressCheckoutEnabled(): bool
    {
        if ($this->getApplePayLocation() !== 2) {
            return false;
        }

        return (bool) $this->stripe->isExpressCheckoutEnabled();
    }

    protected function getApplePayLocation(): int
    {
        return (int) Mage::getStoreConfig('payment/stripe_payments/apple_pay_location');
    }
}
