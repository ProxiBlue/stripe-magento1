<?php

/**
 * Extends Stripe_Payments_Model_PaymentIntent to wire customer + setup_future_usage
 * onto the PaymentIntent when a logged-in customer opts to save their card.
 *
 * Graphiti incidents:
 *  [0fb952a6] helper-extension pattern — extend, never fork Stripe core
 *  [355015b7] save_payment_method toggle is #320 code; reconcile here
 *  [2150ac5e] cus_ IDs are real-ID risk — never log raw Stripe customer IDs
 */
class Uptactics_Stripe_Model_PaymentIntent extends Stripe_Payments_Model_PaymentIntent
{
    /**
     * Whether the current setPaymentMethod call has save=true.
     * Gates setup_future_usage; does NOT gate customer assignment for saved-PM path.
     */
    private bool $_saveCardRequested = false;

    /**
     * Whether the PM being attached starts with pm_ (i.e. is a Stripe PaymentMethod id,
     * which is required on a PaymentIntent when the customer field is set).
     */
    private bool $_isPaymentMethodId = false;

    /**
     * Record the save flag and PM type before delegating to the parent.
     */
    public function setPaymentMethod($paymentMethodId, $save = false, $update = true)
    {
        $this->_saveCardRequested = (bool) $save;
        $this->_isPaymentMethodId = (strpos((string) $paymentMethodId, 'pm_') === 0);
        return parent::setPaymentMethod($paymentMethodId, $save, $update);
    }

    /**
     * Called by parent::setPaymentMethod when a new PaymentMethod is attached.
     *
     * Two independent paths:
     *
     * A) customer path — runs when: pm_ id AND logged-in customer has a Stripe cus_ id.
     *    Ensures the PI carries the customer field so Stripe can confirm against the PM.
     *    Fires regardless of _saveCardRequested (returning customers selecting a saved card
     *    also need the customer field, even without ticking "save card").
     *
     * B) save-card path — runs ONLY when _saveCardRequested=true (new-card save flow):
     *    Sets setup_future_usage='on_session' and reconciles save_payment_method toggle.
     */
    public function setCustomer()
    {
        $customerId = $this->helper->getCustomerStripeId();

        // Path A: set customer on PI when pm_ id + logged-in customer has cus_.
        // Required even when save_card=false so Stripe can confirm against a saved PM.
        if ($this->_isPaymentMethodId && $customerId) {
            $this->helper->ensureStripeCustomer();
            $customerId = $this->helper->getCustomerStripeId();

            if ($customerId) {
                if (!empty($this->paymentIntent->customer) && $this->paymentIntent->customer !== $customerId) {
                    throw new \Exception("Cannot update Stripe customer once set on the Payment Intent");
                }

                $this->paymentIntent->customer = $customerId;
            }
        }

        // Path B: setup_future_usage only when explicitly saving a new card.
        if (!$this->_saveCardRequested || !$customerId) {
            return;
        }

        if (empty($this->paymentIntent->setup_future_usage)) {
            $this->paymentIntent->setup_future_usage = 'on_session';
        }

        // Reconcile with #320 save_payment_method toggle — one canonical field only.
        if (!empty($this->paymentIntent->save_payment_method)) {
            $this->paymentIntent->save_payment_method = false;
        }
    }

    /**
     * Prepare PaymentIntent params for an off-session charge against a
     * customer's saved PaymentMethod selected via the admin VT picker.
     *
     * Sets payment_method, customer, off_session=true, confirm=true onto
     * $this->params so that the next \Stripe\PaymentIntent::create() call
     * charges the saved PM directly without requiring 3DS interaction.
     *
     * [a372f0cf] MOTO exemption: off_session path does not set moto=true;
     * moto is applied only in the confirmAndAssociateWithOrder confirm() path
     * and is scoped to the admin config flag — these are orthogonal.
     *
     * @param string $paymentMethodId  Stripe pm_xxx ID from cc_saved field
     * @param string $stripeCustomerId Stripe cus_xxx ID for the customer
     */
    public function setSavedCardAdminOffSession(string $paymentMethodId, string $stripeCustomerId): self
    {
        $this->params['payment_method'] = $paymentMethodId;
        $this->params['customer']       = $stripeCustomerId;
        $this->params['off_session']    = true;
        $this->params['confirm']        = true;

        return $this;
    }
}
