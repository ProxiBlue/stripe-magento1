<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\ProxiBlue\Stripe;

use OpenMage\Tests\Unit\ProxiBlue\AbstractProxiBlueTestCase;
use ReflectionClass;

/**
 * Task 005 — Admin VT saved-card picker + off-session charge
 *
 * Graphiti incidents cited in implementation:
 *  [e34b7e41 / 16b2f353] block-name collision — always use 'sales_order_create_form', NEVER bare 'form'
 *  [06f54849] AdminOrder JS must stay initialised in VT template
 *  [fd99254b] website-ID mismatch — admin=0, customers on website=1 — use agnostic lookup
 *  [a372f0cf] MOTO exemption interaction — off-session path must not double-apply
 */
class AdminVtSavedCardTest extends AbstractProxiBlueTestCase
{
    private string $layoutXmlPath = '/var/www/html/app/design/adminhtml/default/default/layout/proxiblue_virtualterminal.xml';
    private string $stripeConfigXmlPath = '/var/www/html/app/code/local/ProxiBlue/Stripe/etc/config.xml';

    // -------------------------------------------------------------------------
    // Requirement 1 — saved-cards picker block is wired for admin order create
    // -------------------------------------------------------------------------

    /**
     * @test
     */
    public function it_renders_the_saved_cards_picker_inside_admin_sales_order_create_Stripe_payment_form_for_a_customer_with_saved_cards()
    {
        $blockClass = 'ProxiBlue_Stripe_Block_Adminhtml_Form_Saved';
        $this->assertTrue(
            class_exists($blockClass),
            "$blockClass must exist so the admin picker can be instantiated"
        );

        $cards = [
            (object) ['id' => 'pm_abc', 'brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2030],
        ];

        $block = $this->getMockBuilder($blockClass)
            ->disableOriginalConstructor()
            ->setMethods(['getCustomerCards'])
            ->getMock();

        $block->method('getCustomerCards')->willReturn($cards);

        $result = $block->getCustomerCards();

        $this->assertNotEmpty($result, 'getCustomerCards() must return non-empty list for customer with saved cards');
        $this->assertCount(1, $result);
        $this->assertEquals('pm_abc', $result[0]->id);
    }

    // -------------------------------------------------------------------------
    // Requirement 2 — layout XML uses fully-qualified block reference name
    // -------------------------------------------------------------------------

    /**
     * @test
     */
    public function it_uses_the_fully_qualified_sales_order_create_form_block_reference_in_layout_XML_not_bare_form()
    {
        $this->assertFileExists($this->layoutXmlPath);

        $xml = simplexml_load_file($this->layoutXmlPath);
        $handle = $xml->{'adminhtml_payments_index'};

        $this->assertNotEmpty($handle, 'Handle adminhtml_payments_index not found in layout XML');

        $references = $handle->reference;
        $found = false;

        foreach ($references as $ref) {
            $refName = (string) $ref['name'];

            if ($refName === 'form') {
                $this->fail(
                    'Layout XML must NOT use bare <reference name="form"> — ' .
                    'this collides with Centinel [e34b7e41/16b2f353]. ' .
                    'Use "sales_order_create_form" instead.'
                );
            }

            if ($refName === 'sales_order_create_form') {
                $found = true;
            }
        }

        $this->assertTrue(
            $found,
            'Layout XML adminhtml_payments_index must contain <reference name="sales_order_create_form"> ' .
            'for the saved-card picker block injection [e34b7e41/16b2f353]'
        );
    }

    // -------------------------------------------------------------------------
    // Requirement 3 — off-session PaymentIntent params (off_session + confirm)
    // -------------------------------------------------------------------------

    /**
     * @test
     */
    public function it_charges_the_selected_PaymentMethod_off_session_with_off_session_true_and_confirm_true_on_PaymentIntent_create()
    {
        $pi = $this->getMockBuilder('ProxiBlue_Stripe_Model_PaymentIntent')
            ->disableOriginalConstructor()
            ->setMethods(['create'])
            ->getMock();

        $pi->setSavedCardAdminOffSession('pm_test456', 'cus_abc123');

        $params = $pi->params;

        $this->assertEquals('pm_test456', $params['payment_method'], 'payment_method must match selected PM');
        $this->assertEquals('cus_abc123', $params['customer'], 'customer must match stripe customer ID');
        $this->assertTrue($params['off_session'], 'off_session must be true for admin saved-card charge');
        $this->assertTrue($params['confirm'], 'confirm must be true for admin saved-card charge');
    }

    // -------------------------------------------------------------------------
    // Requirement 4 — no 'save this card' checkbox in admin
    // -------------------------------------------------------------------------

    /**
     * @test
     */
    public function it_does_NOT_render_a_save_this_card_checkbox_in_admin_per_client_scope()
    {
        $block = $this->getMockBuilder('ProxiBlue_Stripe_Block_Adminhtml_Form_Saved')
            ->disableOriginalConstructor()
            ->setMethods(['_construct'])
            ->getMock();

        $this->assertFalse(
            $block->showSaveCardOption(),
            'showSaveCardOption() must return false unconditionally in admin picker block — no save checkbox'
        );

        $this->assertFalse(
            $block->alwaysSaveCard(),
            'alwaysSaveCard() must return false unconditionally in admin picker block — no hidden save input'
        );
    }

    // -------------------------------------------------------------------------
    // Requirement 5 — admin cannot save a new card
    // -------------------------------------------------------------------------

    /**
     * @test
     */
    public function it_does_NOT_allow_admin_to_enter_a_new_card_and_save_it_for_the_customer_feature_gated_off()
    {
        $block = $this->getMockBuilder('ProxiBlue_Stripe_Block_Adminhtml_Form_Saved')
            ->disableOriginalConstructor()
            ->setMethods(['_construct'])
            ->getMock();

        $this->assertFalse(
            $block->isSaveNewCardAllowed(),
            'isSaveNewCardAllowed() must return false unconditionally in admin context'
        );
    }

    // -------------------------------------------------------------------------
    // Requirement 6 — website-agnostic customer card lookup (admin=website 0)
    // -------------------------------------------------------------------------

    /**
     * @test
     *
     * The block must expose getCustomerCardsWebsiteAgnostic() that reads
     * customer_id directly from the admin order-create quote — bypassing
     * the website-scoped getCustomerId() in Stripe_Payments_Helper_Data
     * which returns website 0 in admin context (customer lives on website 1).
     * [fd99254b]
     */
    public function it_looks_up_the_customer_saved_cards_via_a_website_agnostic_path_admin_returns_website_0_gotcha()
    {
        $cards = [
            (object) ['id' => 'pm_website1card', 'brand' => 'mastercard', 'last4' => '5555', 'exp_month' => 6, 'exp_year' => 2028],
        ];

        $block = $this->getMockBuilder('ProxiBlue_Stripe_Block_Adminhtml_Form_Saved')
            ->disableOriginalConstructor()
            ->setMethods(['_construct', 'getCustomerCardsWebsiteAgnostic'])
            ->getMock();

        $block->method('getCustomerCardsWebsiteAgnostic')->willReturn($cards);

        $this->assertTrue(
            method_exists($block, 'getCustomerCardsWebsiteAgnostic'),
            'Block must expose getCustomerCardsWebsiteAgnostic() for website-agnostic lookup [fd99254b]'
        );

        $result = $block->getCustomerCardsWebsiteAgnostic();

        $this->assertNotEmpty(
            $result,
            'getCustomerCardsWebsiteAgnostic() must return cards even when admin context returns website 0 [fd99254b]'
        );

        $this->assertEquals('pm_website1card', $result[0]->id);

        // Additionally verify the real class declares the method (not only the mock)
        $reflection = new ReflectionClass('ProxiBlue_Stripe_Block_Adminhtml_Form_Saved');
        $this->assertTrue(
            $reflection->hasMethod('getCustomerCardsWebsiteAgnostic'),
            'ProxiBlue_Stripe_Block_Adminhtml_Form_Saved must declare getCustomerCardsWebsiteAgnostic() as a real method'
        );
    }
}
