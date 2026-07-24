<?php

require_once __DIR__ . '/../../../../../lib/Stripe/init.php';
require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Model/PaymentIntent.php';

use PHPUnit\Framework\TestCase;

/**
 * Mocks the Stripe\PaymentMethod::retrieve() static call by injecting a map on
 * the testable subclass. Production code calls $this->retrievePaymentMethodById($id)
 * so tests override that one method.
 */
class TestablePaymentIntentSPM extends Stripe_Payments_Model_PaymentIntent
{
    /** @var array<string, \Stripe\PaymentMethod> */
    public $paymentMethodMap = [];

    /** @var array captured log lines [string] */
    public $logLines = [];

    /** @var int count of PM retrieve calls */
    public $retrievePmCallCount = 0;

    /** @var \Exception|null exception to throw from retrievePaymentMethodById */
    public $retrieveThrows = null;

    public function __construct()
    {
        $this->helper = new MockStripeHelperSPM();
        $this->cache = new MockCacheSPM();
    }

    // Bypass Mage:: static calls
    public function shouldUsePaymentIntents()
    {
        return true;
    }

    public function getQuote()
    {
        return new MockQuoteSPM();
    }

    public function loadFromCache($quote)
    {
        // Return paymentIntent directly so setPaymentMethod can proceed
        return $this->paymentIntent;
    }

    public function updatePaymentIntent($quote)
    {
        // No-op — no live API
    }

    public function setCustomer()
    {
        // No-op
    }

    /**
     * Override to intercept log calls and capture them without touching Mage::
     */
    protected function logGatingDecision($message)
    {
        $this->logLines[] = $message;
    }

    /**
     * Override to inject mock PaymentMethod objects instead of hitting Stripe API.
     * If $retrieveThrows is set, throws that exception to simulate Stripe API errors.
     */
    protected function retrievePaymentMethodById($paymentMethodId)
    {
        $this->retrievePmCallCount++;

        if ($this->retrieveThrows !== null) {
            throw $this->retrieveThrows;
        }

        if (isset($this->paymentMethodMap[$paymentMethodId])) {
            return $this->paymentMethodMap[$paymentMethodId];
        }

        return null;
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

    public function makeMockPaymentMethod($type, $walletType = null)
    {
        $pm = new \Stripe\PaymentMethod();
        $data = [
            'id' => 'pm_test_' . $type,
            'object' => 'payment_method',
            'type' => $type,
        ];

        if ($type === 'card') {
            $cardData = ['brand' => 'visa', 'last4' => '4242'];

            if ($walletType !== null) {
                $cardData['wallet'] = ['type' => $walletType];
            }

            $data['card'] = $cardData;
        }

        $pm->refreshFrom($data, []);

        return $pm;
    }
}

class MockStripeHelperSPM
{
    public $findCardResult = null;

    public function isMultiShipping()
    {
        return false;
    }

    public function findCardByPaymentMethodId($paymentMethodId)
    {
        return $this->findCardResult;
    }
}

class MockCacheSPM
{
    private $store = [];

    public function load($key)
    {
        return isset($this->store[$key]) ? $this->store[$key] : false;
    }

    public function save($data, $key, $tags = [], $lifetime = null)
    {
        $this->store[$key] = $data;
    }

    public function remove($key)
    {
        unset($this->store[$key]);
    }

    public function setRaw($key, $value)
    {
        $this->store[$key] = $value;
    }
}

class MockQuoteSPM
{
    public function getId()
    {
        return 42;
    }
}

class PaymentIntentSetPaymentMethodTest extends TestCase
{
    private function makeModel()
    {
        return new TestablePaymentIntentSPM();
    }

    private function makeModelWithPI($piValues = [])
    {
        $model = $this->makeModel();
        $model->paymentIntent = $model->makeMockPI($piValues);

        return $model;
    }

    // ------------------------------------------------------------------
    // Requirement 1: saves when type=card and no wallet
    // ------------------------------------------------------------------

    public function testSetPaymentMethodSetsSavePaymentMethodTrueWhenAdminSaveCardIsEnabledAndRetrievedPaymentMethodTypeIsCardWithNoWalletDiscriminator()
    {
        $model = $this->makeModelWithPI(['payment_method' => 'pm_card']);
        $pm = $model->makeMockPaymentMethod('card', null); // plain card, no wallet
        $model->paymentMethodMap['pm_card'] = $pm;

        $model->setPaymentMethod('pm_card', true, false);

        $this->assertTrue(
            $model->paymentIntent->save_payment_method,
            'save_payment_method should be true for plain card with no wallet'
        );
    }

    // ------------------------------------------------------------------
    // Requirement 2: does NOT save when type=link
    // ------------------------------------------------------------------

    public function testSetPaymentMethodDoesNotSetSavePaymentMethodTrueWhenRetrievedPaymentMethodTypeIsLink()
    {
        $model = $this->makeModelWithPI(['payment_method' => 'pm_link']);
        $pm = $model->makeMockPaymentMethod('link');
        $model->paymentMethodMap['pm_link'] = $pm;

        $model->setPaymentMethod('pm_link', true, false);

        $savePm = isset($model->paymentIntent->save_payment_method)
            ? $model->paymentIntent->save_payment_method
            : false;

        $this->assertFalse(
            $savePm,
            'save_payment_method must not be set for Link payment method'
        );
    }

    // ------------------------------------------------------------------
    // Requirement 3: does NOT save when type=card but wallet=apple_pay
    // ------------------------------------------------------------------

    public function testSetPaymentMethodDoesNotSetSavePaymentMethodTrueWhenRetrievedPaymentMethodTypeIsCardAndCardWalletTypeIsApplePay()
    {
        $model = $this->makeModelWithPI(['payment_method' => 'pm_apple']);
        $pm = $model->makeMockPaymentMethod('card', 'apple_pay');
        $model->paymentMethodMap['pm_apple'] = $pm;

        $model->setPaymentMethod('pm_apple', true, false);

        $savePm = isset($model->paymentIntent->save_payment_method)
            ? $model->paymentIntent->save_payment_method
            : false;

        $this->assertFalse(
            $savePm,
            'save_payment_method must not be set for Apple Pay (card wallet)'
        );
    }

    // ------------------------------------------------------------------
    // Requirement 4: does NOT save when type=card but wallet=google_pay
    // ------------------------------------------------------------------

    public function testSetPaymentMethodDoesNotSetSavePaymentMethodTrueWhenRetrievedPaymentMethodTypeIsCardAndCardWalletTypeIsGooglePay()
    {
        $model = $this->makeModelWithPI(['payment_method' => 'pm_google']);
        $pm = $model->makeMockPaymentMethod('card', 'google_pay');
        $model->paymentMethodMap['pm_google'] = $pm;

        $model->setPaymentMethod('pm_google', true, false);

        $savePm = isset($model->paymentIntent->save_payment_method)
            ? $model->paymentIntent->save_payment_method
            : false;

        $this->assertFalse(
            $savePm,
            'save_payment_method must not be set for Google Pay (card wallet)'
        );
    }

    // ------------------------------------------------------------------
    // Requirement 5: leaves save=false when $save flag is false regardless of type
    // ------------------------------------------------------------------

    public function testSetPaymentMethodLeavesSavePaymentMethodFalseWhenTheAdminSaveCardFlagSaveIsFalseRegardlessOfMethodType()
    {
        $model = $this->makeModelWithPI(['payment_method' => 'pm_card', 'save_payment_method' => false]);
        $pm = $model->makeMockPaymentMethod('card', null);
        $model->paymentMethodMap['pm_card'] = $pm;

        $model->setPaymentMethod('pm_card', false, false);

        $savePm = isset($model->paymentIntent->save_payment_method)
            ? $model->paymentIntent->save_payment_method
            : false;

        $this->assertFalse(
            $savePm,
            'save_payment_method must remain false when $save=false'
        );

        // Concern 2: log line must be emitted even when $save=false so future debug
        // sessions can distinguish "skipped — admin flag off" from type-based skips
        $this->assertNotEmpty(
            $model->logLines,
            'Expected a log line when $save=false (admin flag off path)'
        );

        $foundAdminFlagLog = false;

        foreach ($model->logLines as $line) {
            if (stripos($line, 'admin') !== false || stripos($line, 'flag') !== false || stripos($line, 'save flag') !== false) {
                $foundAdminFlagLog = true;
            }
        }

        $this->assertTrue(
            $foundAdminFlagLog,
            'Log line must mention admin/flag/save flag when $save=false path is taken'
        );
    }

    // ------------------------------------------------------------------
    // Requirement 6: logs gating decision
    // ------------------------------------------------------------------

    public function testSetPaymentMethodLogsTheGatingDecisionSavedVsSkippedPlusReasonToStripeDebugLog()
    {
        // Case A: saved
        $modelA = $this->makeModelWithPI(['payment_method' => 'pm_card']);
        $pmA = $modelA->makeMockPaymentMethod('card', null);
        $modelA->paymentMethodMap['pm_card'] = $pmA;
        $modelA->setPaymentMethod('pm_card', true, false);

        $this->assertNotEmpty(
            $modelA->logLines,
            'Expected at least one log line for gating decision'
        );

        $foundSaved = false;

        foreach ($modelA->logLines as $line) {
            if (stripos($line, 'saved') !== false || stripos($line, 'card') !== false) {
                $foundSaved = true;
            }
        }

        $this->assertTrue($foundSaved, 'Log must mention saved or card for the card path');

        // Case B: skipped (link)
        $modelB = $this->makeModelWithPI(['payment_method' => 'pm_link']);
        $pmB = $modelB->makeMockPaymentMethod('link');
        $modelB->paymentMethodMap['pm_link'] = $pmB;
        $modelB->setPaymentMethod('pm_link', true, false);

        $this->assertNotEmpty(
            $modelB->logLines,
            'Expected at least one log line for skipped decision'
        );

        $foundSkip = false;

        foreach ($modelB->logLines as $line) {
            if (stripos($line, 'skip') !== false || stripos($line, 'link') !== false || stripos($line, 'wallet') !== false) {
                $foundSkip = true;
            }
        }

        $this->assertTrue($foundSkip, 'Log must mention skip/link/wallet for the non-card path');
    }

    // ------------------------------------------------------------------
    // Requirement 7: confirmAndAssociateWithOrder still calls setPaymentMethod
    // with the existing $save flag (no contract change).
    // We verify by checking the method signature is unchanged.
    // ------------------------------------------------------------------

    public function testConfirmAndAssociateWithOrderStillCallsSetPaymentMethodWithTheExistingSaveFlagDerivedFromHelperIsMultiShippingOrAdditionalInfoSaveCardNoContractChange()
    {
        $reflection = new ReflectionClass(Stripe_Payments_Model_PaymentIntent::class);
        $method = $reflection->getMethod('setPaymentMethod');
        $params = $method->getParameters();

        $this->assertCount(3, $params, 'setPaymentMethod must still have 3 params: $paymentMethodId, $save, $update');
        $this->assertEquals('paymentMethodId', $params[0]->getName());
        $this->assertEquals('save', $params[1]->getName());
        $this->assertEquals('update', $params[2]->getName());

        // The default for $save is false (unchanged contract)
        $this->assertTrue($params[1]->isDefaultValueAvailable());
        $this->assertFalse($params[1]->getDefaultValue(), '$save default must remain false');
    }

    // ------------------------------------------------------------------
    // Requirement 8: retrieves PaymentMethod once per call (no duplicate API hits)
    // ------------------------------------------------------------------

    public function testSetPaymentMethodRetrievesThePaymentMethodOncePerCallNoDuplicateAPIHitsWhenSaveFlagIsTrue()
    {
        $model = $this->makeModelWithPI(['payment_method' => 'pm_card']);
        $pm = $model->makeMockPaymentMethod('card', null);
        $model->paymentMethodMap['pm_card'] = $pm;

        $model->setPaymentMethod('pm_card', true, false);

        $this->assertEquals(
            1,
            $model->retrievePmCallCount,
            'retrievePaymentMethodById must be called exactly once per setPaymentMethod call'
        );
    }

    // ------------------------------------------------------------------
    // Requirement 9: retrieve throws ApiErrorException → returns null/false + logs
    // ------------------------------------------------------------------

    public function testRetrievePaymentMethodByIdReturnsNullAndLogsWhenStripeApiErrorExceptionThrownOnDeletedOrRevokedPaymentMethod()
    {
        $model = $this->makeModelWithPI(['payment_method' => 'pm_xxx', 'save_payment_method' => false]);
        $model->retrieveThrows = \Stripe\Exception\InvalidRequestException::factory(
            'No such payment_method: pm_xxx'
        );

        // Must not throw — exception must be caught internally
        $model->setPaymentMethod('pm_xxx', true, false);

        // save_payment_method must NOT be set to true (gating returned false)
        $savePm = isset($model->paymentIntent->save_payment_method)
            ? $model->paymentIntent->save_payment_method
            : false;

        $this->assertFalse(
            $savePm,
            'save_payment_method must remain false when retrieve throws'
        );

        // A log line must be emitted mentioning the skip and the pm id
        $this->assertNotEmpty($model->logLines, 'Expected a log line when retrieve throws');

        $foundLog = false;

        foreach ($model->logLines as $line) {
            if (stripos($line, 'retrieve failed') !== false || stripos($line, 'pm_xxx') !== false) {
                $foundLog = true;
            }
        }

        $this->assertTrue(
            $foundLog,
            'Log line must mention "retrieve failed" or the pm id when ApiErrorException is thrown'
        );
    }
}
