<?php

// Bootstrap already loaded Mage.php and vendor/autoload.php
// Just load the Stripe SDK init and the class under test
require_once __DIR__ . '/../../../../../lib/Stripe/init.php';
require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Model/PaymentIntent.php';

use PHPUnit\Framework\TestCase;

/**
 * Testable subclass that bypasses Mage:: statics and Stripe API calls.
 */
class TestablePaymentIntent extends Stripe_Payments_Model_PaymentIntent
{
    public $capturedCreateParams = null;
    public $mockStripePI = null;

    public function __construct()
    {
        $this->helper = new MockStripeHelper();
        $this->cache = new MockCache();
    }

    public function makeMockPI($values = [])
    {
        $pi = new \Stripe\PaymentIntent();
        $defaults = [
            'id' => 'pi_test123',
            'amount' => 1000,
            'currency' => 'usd',
            'status' => 'requires_payment_method',
            'capture_method' => 'automatic',
            'payment_method_types' => [],
            'automatic_payment_methods' => null,
        ];
        $pi->refreshFrom(array_merge($defaults, $values), []);
        return $pi;
    }

    protected function retrievePaymentIntent($paymentIntentId)
    {
        return $this->mockStripePI;
    }

    public function isInvalid($quote)
    {
        return false;
    }

    protected function hasPaymentActionChanged()
    {
        return false;
    }

    public function destroy($quoteId, $cancelPaymentIntent = false)
    {
        $key = 'payment_intent_' . $quoteId;
        $this->cache->remove($key);
        $this->paymentIntent = null;
        $this->params = [];
        if (isset($this->paymentIntentsCache[$key]))
            unset($this->paymentIntentsCache[$key]);
    }

    public function getCaptureMethod()
    {
        return self::CAPTURE_METHOD_AUTOMATIC;
    }

    public function exposeGetParamsFrom($quote)
    {
        return $this->getParamsFrom($quote);
    }

    public function exposeAlreadyCreated($amount, $currency, $methods)
    {
        return $this->alreadyCreated($amount, $currency, $methods);
    }

    public function exposeSamePaymentMethods($methods)
    {
        return $this->samePaymentMethods($methods);
    }

    public function exposeLoadFromCache($quote)
    {
        return $this->loadFromCache($quote);
    }
}

class MockStripeHelper
{
    public function isMultiShipping() { return false; }
    public function isZeroDecimal($currency) { return false; }
}

class MockCache
{
    private $store = [];
    public function load($key) { return isset($this->store[$key]) ? $this->store[$key] : false; }
    public function save($data, $key, $tags = [], $lifetime = null) { $this->store[$key] = $data; }
    public function remove($key) { unset($this->store[$key]); }
    public function setRaw($key, $value) { $this->store[$key] = $value; }
}

class MockQuote
{
    private $data;
    public function __construct($data = [])
    {
        $this->data = array_merge([
            'id' => 42,
            'grand_total' => 10.00,
            'base_grand_total' => 10.00,
            'quote_currency_code' => 'usd',
            'base_currency_code' => 'usd',
            'is_virtual' => true,
        ], $data);
    }
    public function getId() { return $this->data['id']; }
    public function getQuoteId() { return $this->data['id']; }
    public function getGrandTotal() { return $this->data['grand_total']; }
    public function getBaseGrandTotal() { return $this->data['base_grand_total']; }
    public function getQuoteCurrencyCode() { return $this->data['quote_currency_code']; }
    public function getBaseCurrencyCode() { return $this->data['base_currency_code']; }
    public function getIsVirtual() { return $this->data['is_virtual']; }
    public function getShippingAddress() { return null; }
}

class PaymentIntentTest extends TestCase
{
    private function makeModel()
    {
        return new TestablePaymentIntent();
    }

    private function makeQuote($data = [])
    {
        return new MockQuote($data);
    }

    public function test_it_creates_a_PaymentIntent_with_automatic_payment_methods_enabled_true_instead_of_payment_method_types_card()
    {
        $model = $this->makeModel();
        $quote = $this->makeQuote();

        $params = $model->exposeGetParamsFrom($quote);

        $this->assertArrayHasKey('automatic_payment_methods', $params);
        $this->assertTrue($params['automatic_payment_methods']['enabled']);
        $this->assertArrayNotHasKey('payment_method_types', $params);
    }

    public function test_it_omits_payment_method_types_from_the_request_when_automatic_payment_methods_is_in_use()
    {
        $model = $this->makeModel();
        $quote = $this->makeQuote();

        $params = $model->exposeGetParamsFrom($quote);

        $this->assertArrayNotHasKey('payment_method_types', $params);
    }

    public function test_samePaymentMethods_returns_true_when_both_params_and_PI_use_automatic_payment_methods_no_false_cache_invalidation()
    {
        $model = $this->makeModel();
        $quote = $this->makeQuote();

        // Set up params in automatic mode (no payment_method_types key)
        $model->exposeGetParamsFrom($quote);

        // PI also has automatic_payment_methods enabled (no static payment_method_types)
        $model->paymentIntent = $model->makeMockPI([
            'automatic_payment_methods' => ['enabled' => true],
            'payment_method_types' => [],
        ]);

        // samePaymentMethods should return true (same mode, no false invalidation)
        $this->assertTrue($model->exposeSamePaymentMethods(null));
    }

    public function test_samePaymentMethods_returns_true_when_PI_has_an_empty_or_null_payment_method_types_property_because_automatic_mode_is_active()
    {
        $model = $this->makeModel();
        $quote = $this->makeQuote();

        // Set params to automatic mode
        $model->exposeGetParamsFrom($quote);

        // PI has empty payment_method_types (automatic mode PI from Stripe returns empty list)
        $model->paymentIntent = $model->makeMockPI([
            'automatic_payment_methods' => null, // could be null
            'payment_method_types' => [],        // empty because automatic mode
        ]);

        // params is in automatic mode, so samePaymentMethods must return true
        $this->assertTrue($model->exposeSamePaymentMethods(null));
    }

    public function test_alreadyCreated_still_detects_amount_currency_changes_as_cache_invalidating_even_under_automatic_payment_methods()
    {
        $model = $this->makeModel();
        $quote = $this->makeQuote();
        $model->exposeGetParamsFrom($quote);

        // PI with matching amount/currency
        $model->paymentIntent = $model->makeMockPI([
            'amount' => 1000,
            'currency' => 'usd',
            'automatic_payment_methods' => ['enabled' => true],
        ]);

        // Same amount/currency: alreadyCreated should return true
        $this->assertTrue($model->exposeAlreadyCreated(1000, 'usd', null));

        // Different amount: should return false (cache-invalidating)
        $this->assertFalse($model->exposeAlreadyCreated(2000, 'usd', null));

        // Different currency: should return false
        $this->assertFalse($model->exposeAlreadyCreated(1000, 'eur', null));
    }

    public function test_differentFrom_does_not_throw_an_undefined_index_notice_when_params_lack_payment_method_types_because_automatic_mode_is_in_use()
    {
        $model = $this->makeModel();
        $quote = $this->makeQuote();
        $model->exposeGetParamsFrom($quote);

        // PI in automatic mode, same amount/currency/shipping
        $model->paymentIntent = $model->makeMockPI([
            'amount' => 1000,
            'currency' => 'usd',
            'automatic_payment_methods' => ['enabled' => true],
        ]);

        // differentFrom must not throw an undefined-index PHP notice
        // (convertWarningsToExceptions=true means notice throws an exception)
        $result = $model->differentFrom($quote);

        // Amount and currency match, so should be false
        $this->assertFalse($result);
    }

    public function test_differentFrom_returns_true_when_the_cached_PI_was_created_in_legacy_payment_method_types_card_mode_but_current_params_would_set_automatic_payment_methods_forces_recreate_at_upgrade_boundary()
    {
        $model = $this->makeModel();
        $quote = $this->makeQuote();
        // params now use automatic_payment_methods (new mode)
        $model->exposeGetParamsFrom($quote);

        // PI was created in legacy mode with payment_method_types = ["card"]
        $model->paymentIntent = $model->makeMockPI([
            'amount' => 1000,
            'currency' => 'usd',
            'automatic_payment_methods' => null, // legacy PI: no automatic_payment_methods
            'payment_method_types' => ['card'],  // legacy PI: has explicit card list
        ]);

        // differentFrom must detect mode mismatch and return true (force recreate)
        $this->assertTrue($model->differentFrom($quote));
    }

    public function test_loadFromCache_invalidates_and_recreates_a_PI_whose_mode_does_not_match_the_current_params_legacy_to_automatic_transition()
    {
        $model = $this->makeModel();
        $quote = $this->makeQuote();

        // Set params to automatic mode
        $model->exposeGetParamsFrom($quote);

        // Cache contains a legacy PI id
        $legacyPi = $model->makeMockPI([
            'id' => 'pi_legacy',
            'amount' => 1000,
            'currency' => 'usd',
            'automatic_payment_methods' => null,
            'payment_method_types' => ['card'],
            'status' => 'requires_payment_method',
            'capture_method' => 'automatic',
        ]);

        $model->cache->setRaw('payment_intent_42', 'pi_legacy');
        $model->mockStripePI = $legacyPi;

        // loadFromCache should detect mode mismatch and return null (invalidated)
        $result = $model->exposeLoadFromCache($quote);

        $this->assertNull($result);
        // The paymentIntent should be cleared
        $this->assertNull($model->paymentIntent);
    }

    public function test_loadFromCache_does_NOT_invalidate_a_PI_whose_mode_does_match_the_current_params_steady_state_automatic_mode()
    {
        $model = $this->makeModel();
        $quote = $this->makeQuote();

        // Set params to automatic mode
        $model->exposeGetParamsFrom($quote);

        // PI was also created in automatic mode
        $automaticPi = $model->makeMockPI([
            'id' => 'pi_automatic',
            'amount' => 1000,
            'currency' => 'usd',
            'automatic_payment_methods' => ['enabled' => true],
            'payment_method_types' => [],
            'status' => 'requires_payment_method',
            'capture_method' => 'automatic',
        ]);

        $model->cache->setRaw('payment_intent_42', 'pi_automatic');
        $model->mockStripePI = $automaticPi;

        // loadFromCache should return the PI (not invalidated)
        $result = $model->exposeLoadFromCache($quote);

        $this->assertNotNull($result);
        $this->assertSame($automaticPi, $result);
    }
}
