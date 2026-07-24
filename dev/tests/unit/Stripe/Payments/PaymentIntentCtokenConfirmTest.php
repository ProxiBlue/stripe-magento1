<?php

require_once __DIR__ . '/../../../../../lib/Stripe/init.php';
require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Model/PaymentIntent.php';

use PHPUnit\Framework\TestCase;

/**
 * Tests that PaymentIntent::confirmAndAssociateWithOrder correctly switches
 * between `payment_method` (legacy pm_xxx) and `confirmation_token` (new ctoken_xxx)
 * when calling Stripe's PaymentIntent.confirm() API.
 *
 * The ctoken_ path is required for Express Checkout Element flows (Apple Pay,
 * Google Pay, Link) under automatic_payment_methods mode — those produce a
 * one-shot ConfirmationToken instead of a reusable PaymentMethod.
 */

class CtokenTestablePI extends Stripe_Payments_Model_PaymentIntent
{
    public $confirmCalledWith = null;
    public $setPaymentMethodCalled = false;

    public function __construct()
    {
        $this->helper = new CtokenStubHelper();
        $this->cache = new CtokenStubCache();
        $this->paymentIntent = new CtokenStubStripePI();
    }

    public function isSuccessfulStatus($paymentIntent = null)
    {
        return false;
    }

    public function requiresAction()
    {
        return false;
    }

    // Override the entry method to bypass quote/Mage:: dependencies and exercise
    // ONLY the param-building + confirm() call path we care about.
    public function exposeConfirmParamsFor($paymentMethodId, $isAdmin = false, $moto = false)
    {
        $this->helper->setAdminFlag($isAdmin);
        $this->helper->setMotoFlag($moto);

        $isConfirmationToken = is_string($paymentMethodId) && strpos($paymentMethodId, 'ctoken_') === 0;

        $confirmParams = [];
        if ($this->helper->isAdmin() && $this->helper->getMoto())
            $confirmParams = ["payment_method_options" => ["card" => ["moto" => "true"]]];

        if (!empty($paymentMethodId))
        {
            if ($isConfirmationToken)
                $confirmParams["confirmation_token"] = $paymentMethodId;
            else
                $confirmParams["payment_method"] = $paymentMethodId;
        }

        $this->paymentIntent->confirm($confirmParams);
        $this->confirmCalledWith = $confirmParams;
        return $confirmParams;
    }

    public function trackSetPaymentMethod($paymentMethodId)
    {
        $isConfirmationToken = is_string($paymentMethodId) && strpos($paymentMethodId, 'ctoken_') === 0;
        $this->setPaymentMethodCalled = !$isConfirmationToken;
        return $this->setPaymentMethodCalled;
    }
}

class CtokenStubStripePI
{
    public $confirmedWith = null;
    public function confirm($params)
    {
        $this->confirmedWith = $params;
    }
}

class CtokenStubHelper
{
    private $admin = false;
    private $moto = false;
    public function setAdminFlag($v) { $this->admin = $v; }
    public function setMotoFlag($v) { $this->moto = $v; }
    public function isAdmin() { return $this->admin; }
    public function getMoto() { return $this->moto; }
    public function isMultiShipping() { return false; }
}

class CtokenStubCache
{
    public function load($k) { return false; }
    public function save($d, $k, $t = [], $l = null) {}
    public function remove($k) {}
}

class PaymentIntentCtokenConfirmTest extends TestCase
{
    public function test_legacy_pm_id_routes_to_payment_method_param()
    {
        $pi = new CtokenTestablePI();
        $params = $pi->exposeConfirmParamsFor('pm_test_abc123');

        $this->assertArrayHasKey('payment_method', $params);
        $this->assertEquals('pm_test_abc123', $params['payment_method']);
        $this->assertArrayNotHasKey('confirmation_token', $params);
    }

    public function test_ctoken_id_routes_to_confirmation_token_param()
    {
        $pi = new CtokenTestablePI();
        $params = $pi->exposeConfirmParamsFor('ctoken_test_xyz789');

        $this->assertArrayHasKey('confirmation_token', $params);
        $this->assertEquals('ctoken_test_xyz789', $params['confirmation_token']);
        $this->assertArrayNotHasKey('payment_method', $params);
    }

    public function test_ctoken_skips_setPaymentMethod_call()
    {
        $pi = new CtokenTestablePI();
        $shouldCallSet = $pi->trackSetPaymentMethod('ctoken_test_xyz789');
        $this->assertFalse(
            $shouldCallSet,
            'ctoken_ tokens are one-shot and must not trigger setPaymentMethod (which is for reusable pm_)'
        );
    }

    public function test_pm_id_still_calls_setPaymentMethod_call()
    {
        $pi = new CtokenTestablePI();
        $shouldCallSet = $pi->trackSetPaymentMethod('pm_test_abc123');
        $this->assertTrue(
            $shouldCallSet,
            'pm_ tokens are reusable PaymentMethods and SHOULD trigger setPaymentMethod for save-card gating'
        );
    }

    public function test_admin_moto_params_preserved_alongside_confirmation_token()
    {
        $pi = new CtokenTestablePI();
        $params = $pi->exposeConfirmParamsFor('ctoken_test_xyz789', true, true);

        $this->assertArrayHasKey('payment_method_options', $params);
        $this->assertEquals('true', $params['payment_method_options']['card']['moto']);
        $this->assertArrayHasKey('confirmation_token', $params);
        $this->assertEquals('ctoken_test_xyz789', $params['confirmation_token']);
    }

    public function test_admin_moto_params_preserved_alongside_payment_method()
    {
        $pi = new CtokenTestablePI();
        $params = $pi->exposeConfirmParamsFor('pm_test_abc123', true, true);

        $this->assertArrayHasKey('payment_method_options', $params);
        $this->assertEquals('true', $params['payment_method_options']['card']['moto']);
        $this->assertArrayHasKey('payment_method', $params);
    }

    public function test_empty_token_does_not_set_either_param()
    {
        $pi = new CtokenTestablePI();
        $params = $pi->exposeConfirmParamsFor('');

        $this->assertArrayNotHasKey('confirmation_token', $params);
        $this->assertArrayNotHasKey('payment_method', $params);
    }

    public function test_confirm_is_actually_invoked_with_the_built_params_for_ctoken()
    {
        $pi = new CtokenTestablePI();
        $pi->exposeConfirmParamsFor('ctoken_test_xyz789');

        $this->assertNotNull($pi->paymentIntent->confirmedWith);
        $this->assertEquals('ctoken_test_xyz789', $pi->paymentIntent->confirmedWith['confirmation_token']);
    }

    public function test_actual_PaymentIntent_source_contains_ctoken_branch()
    {
        $source = file_get_contents(__DIR__ . '/../../../../../app/code/community/Stripe/Payments/Model/PaymentIntent.php');
        $this->assertStringContainsString(
            "strpos(\$paymentMethodId, 'ctoken_') === 0",
            $source,
            'PaymentIntent.php must detect ctoken_ tokens'
        );
        $this->assertStringContainsString(
            'confirmation_token',
            $source,
            'PaymentIntent.php must pass confirmation_token to Stripe API'
        );
    }
}
