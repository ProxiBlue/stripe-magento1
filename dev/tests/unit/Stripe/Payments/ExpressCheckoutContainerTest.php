<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Block/ExpressCheckout/Container.php';

use PHPUnit\Framework\TestCase;

/**
 * Testable subclass that bypasses Mage:: statics and Mage_Core_Block_Template constructor.
 * Only overrides getApplePayLocation() and the stripe model injection — all other logic
 * runs through the production Container class.
 */
class TestableExpressCheckoutContainer extends Stripe_Payments_Block_ExpressCheckout_Container
{
    private $stripeModel;
    private $stubApplePayLocation;

    public function __construct($stripeModel, int $applePayLocation = 2)
    {
        // Skip parent constructor (avoids Mage bootstrap requirement)
        $this->stripeModel = $stripeModel;
        $this->stubApplePayLocation = $applePayLocation;
        $this->stripe = $stripeModel;
    }

    protected function getApplePayLocation(): int
    {
        return $this->stubApplePayLocation;
    }
}

/**
 * Stub stripe model for container tests.
 */
class StubStripeMethodForContainer
{
    private bool $enabled;

    public function __construct(bool $enabled = true)
    {
        $this->enabled = $enabled;
    }

    public function isExpressCheckoutEnabled(): bool
    {
        return $this->enabled;
    }
}

/**
 * Tests for the express_checkout/container.phtml template and its supporting block.
 *
 * Requirement: the #payment-request-button mount point must be available on stores
 * where isExpressCheckoutEnabled() is true, even when isApplePayEnabled() is false.
 */
class ExpressCheckoutContainerTest extends TestCase
{
    private string $templatePath = '/var/www/html/app/design/frontend/base/default/template/stripe/payments/form/express_checkout/container.phtml';
    private string $blockPath = '/var/www/html/app/code/community/Stripe/Payments/Block/ExpressCheckout/Container.php';
    private string $methodPhtml = '/var/www/html/app/design/frontend/base/default/template/stripe/payments/form/method.phtml';
    private string $methodPhp = '/var/www/html/app/code/community/Stripe/Payments/Model/Method.php';

    public function test_container_template_file_exists(): void
    {
        $this->assertFileExists(
            $this->templatePath,
            'express_checkout/container.phtml must exist'
        );
    }

    public function test_container_template_renders_div_with_payment_request_button_id(): void
    {
        $content = file_get_contents($this->templatePath);
        $this->assertStringContainsString(
            'id="payment-request-button"',
            $content,
            'Container template must include <div id="payment-request-button">'
        );
    }

    public function test_container_template_is_gated_on_isExpressCheckoutEnabled(): void
    {
        $content = file_get_contents($this->templatePath);
        $this->assertStringContainsString(
            'isExpressCheckoutEnabled',
            $content,
            'Container template must gate rendering on isExpressCheckoutEnabled()'
        );
    }

    public function test_container_template_does_NOT_reference_isApplePayEnabled_as_the_gate(): void
    {
        $content = file_get_contents($this->templatePath);
        $this->assertStringNotContainsString(
            'isApplePayEnabled',
            $content,
            'Container template must NOT be gated on isApplePayEnabled() — ECE works without Apple Pay'
        );
    }

    public function test_method_phtml_includes_express_checkout_container_block_independently_of_applepay_inside(): void
    {
        $content = file_get_contents($this->methodPhtml);
        $this->assertStringContainsString(
            'expressCheckout_container',
            $content,
            'method.phtml must include the expressCheckout_container block'
        );
    }

    public function test_applePay_inside_block_class_still_exists_for_backward_CSS_compat(): void
    {
        $this->assertFileExists(
            '/var/www/html/app/code/community/Stripe/Payments/Block/ApplePay/Inside.php',
            'Block/ApplePay/Inside.php must be kept for backward CSS compat — ECE container supersedes it at OPC step'
        );
    }

    public function test_Method_php_has_isExpressCheckoutEnabled_method(): void
    {
        $content = file_get_contents($this->methodPhp);
        $this->assertStringContainsString(
            'isExpressCheckoutEnabled',
            $content,
            'Method.php must define isExpressCheckoutEnabled()'
        );
    }

    public function test_Method_php_has_getPaymentIntentModel_protected_method_for_lazy_hydration(): void
    {
        $content = file_get_contents($this->methodPhp);
        $this->assertStringContainsString(
            'getPaymentIntentModel',
            $content,
            'Method.php must define protected getPaymentIntentModel() to allow testable lazy hydration'
        );
    }

    public function test_getClientSecret_calls_create_before_reading_secret(): void
    {
        $content = file_get_contents($this->methodPhp);
        // create() must be called inside getClientSecret()
        $this->assertMatchesRegularExpression(
            '/function getClientSecret.*?create\(/s',
            $content,
            'getClientSecret() must call create() on the PaymentIntent model'
        );
    }

    public function test_does_not_render_when_apple_pay_location_is_1(): void
    {
        $stub = new StubStripeMethodForContainer(true);
        $container = new TestableExpressCheckoutContainer($stub, 1);

        $this->assertFalse(
            $container->isExpressCheckoutEnabled(),
            'Must return false when apple_pay_location=1 (top) to avoid duplicate #payment-request-button'
        );
    }

    public function test_does_not_render_when_apple_pay_location_is_3(): void
    {
        $stub = new StubStripeMethodForContainer(true);
        $container = new TestableExpressCheckoutContainer($stub, 3);

        $this->assertFalse(
            $container->isExpressCheckoutEnabled(),
            'Must return false when apple_pay_location=3 (bottom) to avoid duplicate #payment-request-button'
        );
    }

    public function test_renders_when_apple_pay_location_is_2(): void
    {
        $stub = new StubStripeMethodForContainer(true);
        $container = new TestableExpressCheckoutContainer($stub, 2);

        $this->assertTrue(
            $container->isExpressCheckoutEnabled(),
            'Must return true when apple_pay_location=2 (inside method form) and ECE is enabled'
        );
    }
}
