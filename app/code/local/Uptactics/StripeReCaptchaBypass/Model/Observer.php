<?php

/**
 * Rewrites Meetanshi_InvisibleCaptcha_Model_Observer to short-circuit reCAPTCHA
 * verification on the saved-card savePayment path.
 *
 * OPT-IN module — inactive by default. Enable via app/etc/modules/Uptactics_StripeReCaptchaBypass.xml
 * only if your project has the Meetanshi_InvisibleCaptcha vendor module installed AND you
 * want saved-card reuse to bypass reCAPTCHA verification (recommended: saved-card reuse sends
 * no reCAPTCHA token because the card-fields iframe is unmounted and the reCAPTCHA JS is
 * not triggered).
 *
 * Bypass is action-scoped to 'checkout_onepage_savePayment' only. Other Meetanshi-protected
 * actions (customer/account/loginPost, createpost, review/product/post, contacts/index/post)
 * always fall through to the parent verify — no CAPTCHA bypass on non-payment forms.
 */
class Uptactics_StripeReCaptchaBypass_Model_Observer extends Meetanshi_InvisibleCaptcha_Model_Observer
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
