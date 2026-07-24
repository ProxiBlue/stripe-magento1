<?php

class Uptactics_Stripe_Model_InvisibleCaptcha_Observer extends Meetanshi_InvisibleCaptcha_Model_Observer
{
    public function serverVerify($observer)
    {
        $fullActionName = $observer->getEvent()->getControllerAction()->getFullActionName();

        if ($fullActionName === 'checkout_onepage_savePayment') {
            $postPayment = Mage::app()->getRequest()->getPost('payment');

            if (
                is_array($postPayment)
                && !empty($postPayment['cc_saved'])
                && $postPayment['cc_saved'] !== 'new_card'
            ) {
                // Saved-card path — no new token to verify, skip parent CAPTCHA check
                return;
            }
        }

        $this->callParentServerVerify($observer);
    }

    protected function callParentServerVerify($observer)
    {
        parent::serverVerify($observer);
    }
}
