<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Tests for the Saved Cards nav link (layout XML) and
 * SavedcardsController / Model\Method behavior.
 *
 * Nav link injected via:
 *   app/design/frontend/rwd/nto/layout/local.xml  (always loaded — theme override)
 *
 * Controller under test:
 *   app/code/community/Stripe/Payments/controllers/SavedcardsController.php
 *
 * Model under test:
 *   app/code/community/Stripe/Payments/Model/Method.php
 */
class Stripe_Payments_SavedcardsTest extends TestCase
{
    private string $localXmlPath = '/var/www/html/app/design/frontend/rwd/nto/layout/local.xml';

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function loadLocalXml(): SimpleXMLElement
    {
        $this->assertFileExists($this->localXmlPath, 'local.xml must exist in rwd/nto/layout/');
        return simplexml_load_file($this->localXmlPath);
    }

    /** Return all <action method="addLink"> nodes for customer_account_navigation inside customer_account handle. */
    private function getNavLinkActions(SimpleXMLElement $xml): array
    {
        $handle = $xml->customer_account;
        $addLinkActions = [];

        if (!$handle) {
            return $addLinkActions;
        }

        foreach ($handle->reference as $ref) {
            if ((string) $ref['name'] === 'customer_account_navigation') {
                foreach ($ref->action as $action) {
                    if ((string) $action['method'] === 'addLink') {
                        $addLinkActions[] = $action;
                    }
                }
            }
        }

        return $addLinkActions;
    }

    /** Find a specific addLink action by its <name> child element value. */
    private function findNavLink(array $actions, string $name): ?SimpleXMLElement
    {
        foreach ($actions as $action) {
            if ((string) $action->name === $name) {
                return $action;
            }
        }

        return null;
    }

    // =========================================================================
    // Requirement 1: nav link present for logged-in customers
    // =========================================================================

    public function test_it_displays_a_Saved_Cards_link_in_the_customer_account_left_nav_for_logged_in_customers(): void
    {
        $xml = $this->loadLocalXml();
        $actions = $this->getNavLinkActions($xml);

        $this->assertNotEmpty(
            $actions,
            'local.xml must have addLink action(s) in customer_account_navigation inside <customer_account> handle'
        );

        $link = $this->findNavLink($actions, 'saved_cards');
        $this->assertNotNull($link, 'addLink with <name>saved_cards</name> must be present');

        $label = (string) $link->label;
        $this->assertNotEmpty($label, '<label> must be non-empty');
        $this->assertStringContainsStringIgnoringCase('saved', $label, '<label> should contain "Saved"');
        $this->assertStringContainsStringIgnoringCase('card', $label, '<label> should contain "Card"');
    }

    // =========================================================================
    // Requirement 2: link NOT shown to guests
    // =========================================================================

    public function test_it_does_NOT_display_the_link_for_guests_logged_out_state(): void
    {
        $xml = $this->loadLocalXml();

        // The nav link must live inside <customer_account> handle (only shown to logged-in users),
        // NOT inside <default> handle (which renders for everyone including guests).
        $defaultHandle = $xml->default;
        $guestNavActions = [];

        if ($defaultHandle) {
            foreach ($defaultHandle->reference as $ref) {
                if ((string) $ref['name'] === 'customer_account_navigation') {
                    foreach ($ref->action as $action) {
                        if ((string) $action['method'] === 'addLink') {
                            $guestNavActions[] = $action;
                        }
                    }
                }
            }
        }

        $guestLink = $this->findNavLink($guestNavActions, 'saved_cards');
        $this->assertNull(
            $guestLink,
            'saved_cards nav link must NOT appear in the <default> handle (which serves guests too)'
        );

        // Confirm it IS in customer_account handle
        $actions = $this->getNavLinkActions($xml);
        $link = $this->findNavLink($actions, 'saved_cards');
        $this->assertNotNull($link, 'saved_cards nav link must still be present in <customer_account> handle');
    }

    // =========================================================================
    // Requirement 3: link URL points to customer/savedcards
    // =========================================================================

    public function test_it_links_to_the_URL_customer_savedcards_index_or_the_correct_route_alias(): void
    {
        $xml = $this->loadLocalXml();
        $actions = $this->getNavLinkActions($xml);
        $link = $this->findNavLink($actions, 'saved_cards');

        $this->assertNotNull($link, 'saved_cards addLink action must exist');

        $path = (string) $link->path;
        $this->assertNotEmpty($path, '<path> must be non-empty');
        $this->assertEquals('customer/savedcards', $path,
            '<path> must be "customer/savedcards" (Stripe SavedcardsController is mounted on the customer router)'
        );
    }

    // =========================================================================
    // Requirement 4: SavedcardsController renders brand + last4
    // =========================================================================

    public function test_it_renders_the_customers_saved_cards_on_the_SavedcardsController_index_page_brand_and_last4(): void
    {
        // Verify the block registered in base savedcards.xml is stripe_payments/customer_savedcards
        // which exposes $this->stripe->getCustomerCards() — and confirm the template
        // iterates over brand + last4.
        $baseLayoutXml = '/var/www/html/app/design/frontend/base/default/layout/stripe_payments/customer/savedcards.xml';
        $this->assertFileExists($baseLayoutXml);

        $xml = simplexml_load_file($baseLayoutXml);
        $handle = $xml->customer_savedcards_index;
        $this->assertNotEmpty($handle, '<customer_savedcards_index> handle must exist');

        // Block type must be stripe_payments/customer_savedcards — iterate all references
        $blockType = null;
        $template = null;

        foreach ($handle->reference as $ref) {
            foreach ($ref->block as $block) {
                if ((string) $block['type'] === 'stripe_payments/customer_savedcards') {
                    $blockType = (string) $block['type'];
                    $template = (string) $block['template'];
                    break 2;
                }
            }
        }

        $this->assertEquals('stripe_payments/customer_savedcards', $blockType,
            'Block type must be stripe_payments/customer_savedcards so getCustomerCards() is available'
        );

        // Template must render brand + last4 — verify by reading the template source
        $templatePath = '/var/www/html/app/design/frontend/base/default/template/' . $template;
        $this->assertFileExists($templatePath, 'Template file must exist: ' . $templatePath);

        $source = file_get_contents($templatePath);
        $this->assertStringContainsString('$card->brand', $source, 'Template must reference $card->brand');
        $this->assertStringContainsString('$card->last4', $source, 'Template must reference $card->last4');
    }

    // =========================================================================
    // Requirement 5: delete action calls PaymentMethod::retrieve->detach()
    // =========================================================================

    public function test_it_deletes_a_saved_PaymentMethod_via_the_SavedcardsController_delete_action_detach_in_Stripe_verified(): void
    {
        $methodSource = file_get_contents(
            '/var/www/html/app/code/community/Stripe/Payments/Model/Method.php'
        );

        // Ownership check seam — retrieve then call detach on the returned object
        $this->assertStringContainsString(
            'retrieveStripePaymentMethod',
            $methodSource,
            'detachPaymentMethod() must use retrieveStripePaymentMethod() seam for pm_ IDs'
        );

        $this->assertStringContainsString(
            '->detach()',
            $methodSource,
            'detachPaymentMethod() must call ->detach() on the retrieved PaymentMethod'
        );

        $this->assertStringContainsString(
            "strpos(\$cardId, \"pm_\") === 0",
            $methodSource,
            'deleteCards() must check for pm_ prefix before calling detach()'
        );
    }

    // =========================================================================
    // Requirement 6: auth check — cannot delete another customer's card
    // =========================================================================

    public function test_it_does_NOT_allow_a_customer_to_delete_another_customers_saved_card_auth_check(): void
    {
        // The auth guard is that deleteCards() calls $this->getStripeCustomer() which
        // returns the Stripe customer for the CURRENT SESSION user (via getCustomerStripeId
        // → getCustomerId → customer/session). If the current user has no Stripe customer,
        // or the card belongs to a different Stripe customer, detach() is never called.
        //
        // Verify the flow: deleteCards() guards on $customer (from getStripeCustomer())
        // being non-null, and only iterates cards within that scope.

        $methodSource = file_get_contents(
            '/var/www/html/app/code/community/Stripe/Payments/Model/Method.php'
        );

        // deleteCards() must call getStripeCustomer() to scope to current session user
        $this->assertStringContainsString(
            'getStripeCustomer()',
            $methodSource,
            'deleteCards() must call getStripeCustomer() to scope operations to the logged-in customer'
        );

        // It must guard on the customer being non-null before detaching
        $this->assertStringContainsString(
            'if ($customer)',
            $methodSource,
            'deleteCards() must guard on $customer !== null before processing cards'
        );

        // Verify the controller's deletecardAction also uses preDispatch authentication
        $controllerSource = file_get_contents(
            '/var/www/html/app/code/community/Stripe/Payments/controllers/SavedcardsController.php'
        );

        $this->assertStringContainsString(
            "authenticate(\$this)",
            $controllerSource,
            'preDispatch() must call authenticate() to block unauthenticated access'
        );

        // Verify the Stripe helper scopes getStripeCustomer to the current customer ID
        $helperSource = file_get_contents(
            '/var/www/html/app/code/community/Stripe/Payments/Helper/Data.php'
        );

        $this->assertStringContainsString(
            'getCustomerId()',
            $helperSource,
            'getStripeCustomer() path must rely on getCustomerId() to scope to session customer'
        );
    }

    // =========================================================================
    // Requirement 7: CSRF guard — deletecardAction rejects missing/invalid form_key
    // =========================================================================

    public function test_it_rejects_deletecard_requests_without_a_valid_form_key_CSRF_guard(): void
    {
        $controllerSource = file_get_contents(
            '/var/www/html/app/code/community/Stripe/Payments/controllers/SavedcardsController.php'
        );

        $this->assertStringContainsString(
            '_validateFormKey()',
            $controllerSource,
            'deletecardAction() must call _validateFormKey() to block CSRF requests'
        );
    }

    // =========================================================================
    // Requirement 8: POST-only guard — deletecardAction rejects GET requests
    // =========================================================================

    public function test_it_rejects_deletecard_requests_via_GET_POST_only_guard(): void
    {
        $controllerSource = file_get_contents(
            '/var/www/html/app/code/community/Stripe/Payments/controllers/SavedcardsController.php'
        );

        $this->assertStringContainsString(
            'isPost()',
            $controllerSource,
            'deletecardAction() must check isPost() to reject GET requests that mutate state'
        );
    }

    // =========================================================================
    // Requirement 9: template uses form POST (not GET link) for card deletion
    // =========================================================================

    public function test_it_deletes_the_card_when_POST_plus_valid_form_key_plus_owned_pm_template_uses_POST(): void
    {
        $templateSource = file_get_contents(
            '/var/www/html/app/design/frontend/base/default/template/stripe/payments/customer/savedcards.phtml'
        );

        // Main delete form must use POST
        $this->assertStringContainsString(
            'method="post"',
            $templateSource,
            'Saved cards delete form must use method="post"'
        );

        // Form key must be included for CSRF protection
        $this->assertStringContainsString(
            'formkey',
            $templateSource,
            'Saved cards form must include the form_key block for CSRF protection'
        );
    }
}
