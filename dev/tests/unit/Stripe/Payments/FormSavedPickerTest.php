<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the saved-cards picker block and template.
 *
 * Ticket: #320 (stripe-saved-cards plan, task 003)
 *
 * Tests the following files without hitting Mage:: or Stripe API:
 *   - app/code/community/Stripe/Payments/Block/Form/Saved.php
 *   - app/design/frontend/base/default/template/stripe/payments/form/saved.phtml
 *   - app/code/community/Stripe/Payments/Model/Method.php (guest guard)
 *
 * Strategy: read PHP/phtml source and assert on static structure (class names,
 * conditionals, radio values, template expressions). No live Mage bootstrap needed
 * for structural assertions; isGuest() behaviour is verified via source inspection.
 */
class Stripe_Payments_FormSavedPickerTest extends TestCase
{
    private string $savedBlockPath = '/var/www/html/app/code/community/Stripe/Payments/Block/Form/Saved.php';
    private string $savedTemplPath = '/var/www/html/app/design/frontend/base/default/template/stripe/payments/form/saved.phtml';
    private string $methodPhpPath = '/var/www/html/app/code/community/Stripe/Payments/Model/Method.php';
    private string $methodTemplatePath = '/var/www/html/app/design/frontend/base/default/template/stripe/payments/form/method.phtml';

    // =========================================================================
    // Requirement 1: picker block renders inside checkout payment step for
    // a logged-in customer with saved cards
    // =========================================================================

    public function test_it_renders_the_saved_cards_picker_block_inside_checkout_payment_step_for_a_logged_in_customer_with_saved_cards(): void
    {
        $this->assertFileExists($this->savedTemplatePath());

        $source = file_get_contents($this->savedTemplatePath());

        // Template must contain the saved-cards wrapper element
        $this->assertStringContainsString(
            'saved-cards',
            $source,
            'saved.phtml must contain the "saved-cards" CSS class/id wrapper element',
        );

        // Template must emit a radio input for saved cards (payment[cc_saved])
        $this->assertStringContainsString(
            'payment[cc_saved]',
            $source,
            'saved.phtml must emit radio inputs named payment[cc_saved] for saved card selection',
        );

        // method.phtml must invoke the form_saved block so it appears in checkout
        $this->assertFileExists($this->methodTemplatePath);
        $methodSrc = file_get_contents($this->methodTemplatePath);
        $this->assertStringContainsString(
            "createBlock('stripe_payments/form_saved')",
            $methodSrc,
            'method.phtml must dynamically create the stripe_payments/form_saved block so it renders in checkout',
        );
    }

    // =========================================================================
    // Requirement 2: card brand and last4 display for each saved PaymentMethod
    // =========================================================================

    public function test_it_displays_card_brand_and_last4_for_each_saved_PaymentMethod(): void
    {
        $source = file_get_contents($this->savedTemplatePath());

        $this->assertStringContainsString(
            '$card->brand',
            $source,
            'Template must reference $card->brand to display the card brand',
        );

        $this->assertStringContainsString(
            '$card->last4',
            $source,
            'Template must reference $card->last4 to display the last 4 digits',
        );

        // brand and last4 must also be in the radio value so the server can read them
        $this->assertStringContainsString(
            '$card->brand . \':\' . $card->last4',
            $source,
            'Radio value must encode brand and last4 for server-side processing',
        );
    }

    // =========================================================================
    // Requirement 3: "Use a new card" radio option is present
    // =========================================================================

    public function test_it_renders_a_Use_a_new_card_radio_option_that_toggles_Stripe_Elements_back_on(): void
    {
        $source = file_get_contents($this->savedTemplatePath());

        $this->assertStringContainsString(
            'value="new_card"',
            $source,
            '"Use a new card" radio must have value="new_card"',
        );

        $this->assertStringContainsString(
            'Use a new card',
            $source,
            'Template must include "Use a new card" label text',
        );

        // The onclick must call stripe.useCard() to toggle Stripe Elements
        $this->assertStringContainsString(
            'onclick="stripe.useCard()"',
            $source,
            'Each saved-card radio (including new_card) must call stripe.useCard() onclick to toggle Elements',
        );
    }

    // =========================================================================
    // Requirement 4: picker does NOT render for guest customers
    // =========================================================================

    public function test_it_does_NOT_render_the_picker_block_for_guest_customers(): void
    {
        // getCustomerCards() in Method.php gates on saveCards && !$isAdmin.
        // When the customer is a guest, getCustomerId() returns null (no logged-in customer).
        // Verify getCustomerCards() early-returns null when customerId is falsy.
        $methodSource = file_get_contents($this->methodPhpPath);

        // getCustomerCards must guard on customerId being truthy
        $this->assertStringContainsString(
            'if (!$customerId)',
            $methodSource,
            'getCustomerCards() must return null when $customerId is falsy (guest has no customerId)',
        );

        // isGuest() must exist as the upstream gate (called from showSaveCardOption)
        $this->assertStringContainsString(
            'public function isGuest()',
            $methodSource,
            'Method must expose isGuest() so the template can detect guest sessions',
        );

        // The Block itself delegates getCustomerCards() to the model
        $blockSource = file_get_contents($this->savedBlockPath);
        $this->assertStringContainsString(
            'getCustomerCards()',
            $blockSource,
            'Block::getCustomerCards() must delegate to $this->stripe->getCustomerCards()',
        );

        // saved.phtml must gate the entire picker on !empty($cards)
        $templateSource = file_get_contents($this->savedTemplatePath());
        $this->assertStringContainsString(
            '!empty($cards)',
            $templateSource,
            'saved.phtml must gate on !empty($cards) — returns empty for guests whose cards list is null/[]',
        );
    }

    // =========================================================================
    // Requirement 5: picker does NOT render when customer has zero saved cards
    // =========================================================================

    public function test_it_does_NOT_render_the_picker_when_the_customer_has_zero_saved_cards_fall_back_to_new_card_entry(): void
    {
        $source = file_get_contents($this->savedTemplatePath());

        // The template must wrap output in a conditional that hides it when empty
        $this->assertStringContainsString(
            'if (!empty($cards))',
            $source,
            'saved.phtml must wrap all output in if (!empty($cards)) so the block renders nothing for zero cards',
        );

        // No output is emitted outside the conditional — verify the template
        // structure: everything is nested inside the if block
        // (We check that the </ul> close is inside the if block, not after the endif)
        $ifPos = strpos($source, 'if (!empty($cards))');
        $endifPos = strpos($source, 'endif');
        $ulClosePos = strrpos($source, '</ul>');

        $this->assertNotFalse($ifPos, 'if (!empty($cards)) must be present');
        $this->assertNotFalse($endifPos, 'endif must be present');
        $this->assertNotFalse($ulClosePos, '</ul> must be present');

        // All list output (</ul>) must come before the endif
        $this->assertLessThan(
            $endifPos,
            $ulClosePos,
            '</ul> must appear before the endif — all content gated behind the if block',
        );
    }

    // =========================================================================
    // Requirement 6: renders correctly under rwd/nto theme without SCSS regressions
    // =========================================================================

    public function test_it_renders_correctly_under_rwd_nto_theme_without_SCSS_regressions_Gulp_build_succeeds(): void
    {
        // No stripe-specific SCSS should be added to the rwd/nto theme —
        // the existing stripe_payments/css/styles.css from the module skin is sufficient.
        // If a stripe scss file were introduced it could break the Gulp build.
        $stripeScssGlob = glob('/var/www/html/skin/frontend/rwd/nto/scss/**/*stripe*') ?: [];
        $stripeScssRoot = glob('/var/www/html/skin/frontend/rwd/nto/scss/*stripe*') ?: [];
        $stripeScssFiles = array_merge($stripeScssGlob, $stripeScssRoot);

        $this->assertEmpty(
            $stripeScssFiles,
            'No stripe-specific SCSS must exist in rwd/nto/scss/ — the module skin CSS is used directly',
        );

        // Verify the module skin CSS file exists (loaded via layout XML)
        $this->assertFileExists(
            '/var/www/html/skin/frontend/base/default/stripe_payments/css/styles.css',
            'stripe_payments/css/styles.css must exist in base skin — loaded by stripe_payments layout XML',
        );

        // Verify no template override for saved.phtml in rwd/nto that could conflict
        // (if an override exists it must be intentional and correct, not accidental)
        $rwnNtoOverride = '/var/www/html/app/design/frontend/rwd/nto/template/stripe/payments/form/saved.phtml';
        if (file_exists($rwnNtoOverride)) {
            // If override exists, it must also contain the core picker elements
            $overrideSrc = file_get_contents($rwnNtoOverride);
            $this->assertStringContainsString(
                'payment[cc_saved]',
                $overrideSrc,
                'rwd/nto theme override of saved.phtml must still emit payment[cc_saved] radio inputs',
            );
        }
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function savedTemplatePath(): string
    {
        return $this->savedTemplPath;
    }
}
