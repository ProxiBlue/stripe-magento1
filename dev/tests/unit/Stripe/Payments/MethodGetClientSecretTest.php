<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../../../lib/Stripe/init.php';
require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Model/Method.php';

use PHPUnit\Framework\TestCase;

/**
 * Stub PaymentIntent model — controls what getClientSecret() returns and records whether create() was called.
 */
class StubPaymentIntentModel
{
    public $createCalled = false;
    private $secret;
    private $throwOnCreate;

    public function __construct($secret = null, bool $throwOnCreate = false)
    {
        $this->secret = $secret;
        $this->throwOnCreate = $throwOnCreate;
    }

    public function getClientSecret()
    {
        return $this->secret;
    }

    public function create($quote = null)
    {
        $this->createCalled = true;

        if ($this->throwOnCreate) {
            throw new \Stripe\Exception\InvalidRequestException('Stripe API down');
        }

        $this->secret = 'pi_test_client_secret_123';

        return $this;
    }
}

/**
 * Stub quote — controls item count and grand total.
 */
class StubQuoteForMethod
{
    private $itemsCount;
    private $grandTotal;

    public function __construct($itemsCount = 1, $grandTotal = 99.00)
    {
        $this->itemsCount = $itemsCount;
        $this->grandTotal = $grandTotal;
    }

    public function getItemsCount()
    {
        return $this->itemsCount;
    }

    public function getGrandTotal()
    {
        return $this->grandTotal;
    }
}

/**
 * Testable subclass of Method that bypasses Mage:: statics.
 */
class TestableMethod extends Stripe_Payments_Model_Method
{
    public $stubPaymentIntentModel;
    public $stubQuote;
    public $isAdminContext = false;
    public $applePayConfig = false;

    public function __construct(
        StubPaymentIntentModel $paymentIntentModel,
        ?StubQuoteForMethod $quote = null,
        bool $isAdmin = false,
        bool $applePayEnabled = false
    ) {
        $this->stubPaymentIntentModel = $paymentIntentModel;
        $this->stubQuote = $quote ?? new StubQuoteForMethod(1, 99.00);
        $this->isAdminContext = $isAdmin;
        $this->applePayConfig = $applePayEnabled;
    }

    protected function getPaymentIntentModel(): StubPaymentIntentModel
    {
        return $this->stubPaymentIntentModel;
    }

    protected function getSessionQuote()
    {
        return $this->stubQuote;
    }

    public function isApplePayEnabled()
    {
        return $this->applePayConfig && !$this->isAdminContext;
    }
}

class MethodGetClientSecretTest extends TestCase
{
    private function makeMethod(
        ?string $existingSecret = null,
        int $itemsCount = 1,
        float $grandTotal = 99.00,
        bool $isAdmin = false,
        bool $applePayEnabled = false
    ): TestableMethod {
        $piModel = new StubPaymentIntentModel($existingSecret);
        $quote = new StubQuoteForMethod($itemsCount, $grandTotal);

        return new TestableMethod($piModel, $quote, $isAdmin, $applePayEnabled);
    }

    private function makeThrowingMethod(int $itemsCount = 1, float $grandTotal = 99.00): TestableMethod
    {
        $piModel = new StubPaymentIntentModel(null, true);
        $quote = new StubQuoteForMethod($itemsCount, $grandTotal);

        return new TestableMethod($piModel, $quote);
    }

    public function test_getClientSecret_lazily_hydrates_PaymentIntent_and_returns_JSON_encoded_secret_for_active_OPC_session_with_non_empty_quote(): void
    {
        // Initially no secret — create() will be called and return one
        $method = $this->makeMethod(null, 1, 99.00);

        $result = $method->getClientSecret();

        $this->assertTrue($method->stubPaymentIntentModel->createCalled, 'create() must be called when secret is null');
        $this->assertNotEquals('null', $result, 'Must not return literal "null" for a valid quote');
        $this->assertEquals('"pi_test_client_secret_123"', $result, 'Must return JSON-encoded client secret string');
    }

    public function test_getClientSecret_returns_null_string_when_quote_is_empty(): void
    {
        // Empty quote (zero items, zero total)
        $method = $this->makeMethod(null, 0, 0.00);

        $result = $method->getClientSecret();

        $this->assertEquals('null', $result, 'Must return literal "null" when quote has no items');
        $this->assertFalse($method->stubPaymentIntentModel->createCalled, 'create() must NOT be called for an empty quote');
    }

    public function test_getClientSecret_skips_create_when_secret_already_available(): void
    {
        // Secret already hydrated — no need to call create()
        $method = $this->makeMethod('pi_already_secret_456');

        $result = $method->getClientSecret();

        $this->assertFalse($method->stubPaymentIntentModel->createCalled, 'create() must NOT be called when secret is already available');
        $this->assertEquals('"pi_already_secret_456"', $result, 'Must return JSON-encoded existing secret');
    }

    public function test_isExpressCheckoutEnabled_returns_true_when_apple_pay_checkout_config_is_on(): void
    {
        $method = $this->makeMethod(null, 1, 99.00, false, true);

        $this->assertTrue($method->isExpressCheckoutEnabled(), 'Must return true when apple_pay_checkout is enabled');
    }

    public function test_isExpressCheckoutEnabled_returns_false_in_admin_context(): void
    {
        $method = $this->makeMethod(null, 1, 99.00, true, true);

        $this->assertFalse($method->isExpressCheckoutEnabled(), 'Must return false in admin context');
    }

    public function test_isExpressCheckoutEnabled_returns_false_when_no_wallet_config_is_on(): void
    {
        $method = $this->makeMethod(null, 1, 99.00, false, false);

        $this->assertFalse($method->isExpressCheckoutEnabled(), 'Must return false when no wallet toggle is on');
    }

    public function test_returns_null_string_when_create_throws_api_error(): void
    {
        $method = $this->makeThrowingMethod(1, 99.00);

        $result = $method->getClientSecret();

        $this->assertEquals('null', $result, 'Must return literal "null" when Stripe API throws during create()');
    }
}
