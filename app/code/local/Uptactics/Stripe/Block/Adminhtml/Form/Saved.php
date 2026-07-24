<?php

/**
 * Admin saved-card picker for the Virtual Terminal / sales_order_create.
 *
 * Extends the Stripe_Payments block with two admin-specific behaviours:
 *  1. getCustomerCards() uses a website-agnostic DB lookup so customers whose
 *     stripe_customers row was written on website_id=1 are found even though
 *     the admin context reports website_id=0 [fd99254b].
 *  2. isSaveNewCardAllowed() always returns false — admin VT must not save
 *     new cards (per client scope, task 005).
 */
class Uptactics_Stripe_Block_Adminhtml_Form_Saved extends Stripe_Payments_Block_Form_Saved
{
    /**
     * Return saved PaymentMethods for the customer whose order is being created.
     *
     * Override parent so we bypass the website-ID dependency in the helper's
     * getCustomerId() path — admin context returns website 0 but customers
     * live on website 1 [fd99254b].
     */
    public function getCustomerCards()
    {
        $cards = $this->getCustomerCardsWebsiteAgnostic();

        return $cards ?: null;
    }

    /**
     * Lookup saved cards via a direct customer-ID path that does not depend on
     * website context — reads customer_id from the admin order-create quote.
     *
     * [fd99254b] website-ID mismatch: admin=0, frontend=1.
     */
    public function getCustomerCardsWebsiteAgnostic(): ?array
    {
        $customerId = Mage::getSingleton('adminhtml/sales_order_create')->getQuote()->getCustomerId();

        if (!$customerId) {
            return null;
        }

        $customerStripeId = $this->helper->getCustomerStripeId($customerId);

        if (!$customerStripeId) {
            return null;
        }

        return $this->helper->listCards($customerStripeId) ?: null;
    }

    /**
     * Admin VT must never allow saving new cards (per client scope, task 005).
     */
    public function isSaveNewCardAllowed(): bool
    {
        return false;
    }

    /**
     * showSaveCardOption always false in admin context — no save checkbox rendered.
     */
    public function showSaveCardOption(): bool
    {
        return false;
    }

    /**
     * alwaysSaveCard always false in admin context — no hidden save input rendered.
     */
    public function alwaysSaveCard(): bool
    {
        return false;
    }
}
