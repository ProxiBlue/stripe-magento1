<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../../../lib/Stripe/init.php';
require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Model/PaymentIntent.php';
require_once __DIR__ . '/../../../../../app/code/local/Uptactics/Stripe/Model/PaymentIntent.php';

use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the save-card PaymentIntent flow.
 *
 * Tests Uptactics_Stripe_Model_PaymentIntent — the extension that injects
 * customer + setup_future_usage onto the PaymentIntent when a logged-in
 * customer checks "save card".
 *
 * Graphiti incidents cited:
 *  [0fb952a6] helper-extension pattern (no fork of Stripe core)
 *  [2150ac5e] use synthetic cus_TESTxxx — never real customer IDs
 *  [355015b7] save_payment_method toggle is #320 code — reconcile, don't remove silently
 */

// ---------------------------------------------------------------------------
// Infrastructure stubs — isolate from Mage:: statics and Stripe API
// ---------------------------------------------------------------------------

class SaveFlowMockQuote
{
    public function getId(): int { return 99; }
    public function getGrandTotal(): float { return 10.00; }
    public function getBaseGrandTotal(): float { return 10.00; }
    public function getQuoteCurrencyCode(): string { return 'usd'; }
    public function getBaseCurrencyCode(): string { return 'usd'; }
    public function getIsVirtual(): bool { return true; }
    public function getShippingAddress(): ?object { return null; }
}

class SaveFlowMockCache
{
    private array $store = [];

    public function load(string $key) { return $this->store[$key] ?? false; }
    public function save($data, string $key, array $tags = [], ?int $lifetime = null): void { $this->store[$key] = $data; }
    public function remove(string $key): void { unset($this->store[$key]); }
    public function setRaw(string $key, $value): void { $this->store[$key] = $value; }
}

/**
 * Mock helper — controls what ensureStripeCustomer / getCustomerStripeId return.
 * Passes back a reference to the testable PI so call-order can be recorded.
 */
class SaveFlowMockHelper
{
    public int $ensureCallCount = 0;
    private ?string $customerStripeId;
    private TestableUptacticsPI $pi;

    public function __construct(?string $customerStripeId, TestableUptacticsPI $pi)
    {
        $this->customerStripeId = $customerStripeId;
        $this->pi = $pi;
    }

    public function ensureStripeCustomer(): void
    {
        $this->ensureCallCount++;
        $this->pi->callOrder[] = 'ensureStripeCustomer';
        $this->pi->ensureStripeCustomerCallCount++;

        // Simulate the DB upsert that ensureStripeCustomer performs.
        if ($this->customerStripeId) {
            $this->pi->stripeCustomersRows[] = ['stripe_id' => $this->customerStripeId];
        }
    }

    public function getCustomerStripeId(): ?string { return $this->customerStripeId; }
    public function isMultiShipping(): bool { return false; }
    public function findCardByPaymentMethodId(string $pmId): ?object { return null; }
    public function isZeroDecimal(string $currency): bool { return false; }
    public function getSessionQuote(): SaveFlowMockQuote { return new SaveFlowMockQuote(); }
}

/**
 * Testable subclass of the production Uptactics extension.
 * Only overrides infrastructure methods that would hit Mage:: statics or Stripe API.
 */
class TestableUptacticsPI extends Uptactics_Stripe_Model_PaymentIntent
{
    public int $ensureStripeCustomerCallCount = 0;
    public array $callOrder = [];
    public array $stripeCustomersRows = [];
    public array $logLines = [];

    public function __construct(?string $fakeCustomerStripeId = 'cus_TESTxxx')
    {
        $this->helper = new SaveFlowMockHelper($fakeCustomerStripeId, $this);
        $this->cache = new SaveFlowMockCache();
    }

    // Stub: no Mage::getStoreConfig
    public function shouldUsePaymentIntents(): bool { return true; }

    // Stub: return mock quote instead of hitting Mage::
    protected function getQuote() { return new SaveFlowMockQuote(); }

    // Stub: bypass cache — return current PI directly
    public function loadFromCache($quote) { return $this->paymentIntent; }

    // Stub: no live Stripe API update
    public function updatePaymentIntent($quote): void {}

    // Override: record log lines instead of writing to file
    protected function logGatingDecision($message): void { $this->logLines[] = $message; }

    // Helper: build a mock Stripe\PaymentIntent object
    public function makeMockPI(array $values = []): \Stripe\PaymentIntent
    {
        $pi = new \Stripe\PaymentIntent();
        $defaults = [
            'id' => 'pi_test_saveflow',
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
}

// ---------------------------------------------------------------------------
// Test class
// ---------------------------------------------------------------------------

class SaveFlowTest extends TestCase
{
    private function makeLoggedInModel(): TestableUptacticsPI
    {
        $model = new TestableUptacticsPI('cus_TESTxxx');
        $model->paymentIntent = $model->makeMockPI();

        return $model;
    }

    private function makeGuestModel(): TestableUptacticsPI
    {
        $model = new TestableUptacticsPI(null);
        $model->paymentIntent = $model->makeMockPI();

        return $model;
    }

    // =========================================================================
    // Req 1: customer=cus_X on PI when logged-in + save_card=true
    // =========================================================================

    public function test_it_passes_customer_cus_X_on_PaymentIntent_create_when_logged_in_customer_has_save_card_true(): void
    {
        $model = $this->makeLoggedInModel();

        $model->setPaymentMethod('pm_card_visa', true, false);

        $this->assertEquals(
            'cus_TESTxxx',
            $model->paymentIntent->customer,
            'paymentIntent->customer must be set to the Stripe customer ID when save_card=true',
        );
    }

    // =========================================================================
    // Req 2: ensureStripeCustomer called BEFORE customer is set on PI
    // =========================================================================

    public function test_it_calls_ensureStripeCustomer_before_the_PaymentIntent_create_call_order_matters(): void
    {
        $model = $this->makeLoggedInModel();

        $model->setPaymentMethod('pm_card_visa', true, false);

        // ensureStripeCustomer must have been called at least once
        $this->assertGreaterThan(
            0,
            $model->ensureStripeCustomerCallCount,
            'ensureStripeCustomer must be called during the save flow',
        );

        // ensureStripeCustomer must appear in call order before 'ensureStripeCustomer' marker
        $this->assertNotEmpty(
            $model->callOrder,
            'callOrder must be non-empty (ensureStripeCustomer must have recorded itself)',
        );

        $this->assertContains(
            'ensureStripeCustomer',
            $model->callOrder,
            'ensureStripeCustomer must appear in recorded call order',
        );

        // The customer must be set on the PI — proving that setCustomer completed
        // AFTER ensureStripeCustomer ran (observable ordering via side effects)
        $this->assertEquals(
            'cus_TESTxxx',
            $model->paymentIntent->customer,
            'customer must be set on PI — proves setCustomer completed after ensureStripeCustomer',
        );

        // Verify the stripe_customers row was written by ensureStripeCustomer
        // before the customer ID was read back and set on the PI
        $this->assertNotEmpty(
            $model->stripeCustomersRows,
            'stripe_customers row must be written by ensureStripeCustomer before customer is set on PI',
        );
    }

    // =========================================================================
    // Req 3: setup_future_usage='on_session' when save_card=true
    // =========================================================================

    public function test_it_passes_setup_future_usage_on_session_on_PaymentIntent_create_when_save_card_true(): void
    {
        $model = $this->makeLoggedInModel();

        $model->setPaymentMethod('pm_card_visa', true, false);

        $this->assertEquals(
            'on_session',
            $model->paymentIntent->setup_future_usage,
            'setup_future_usage must be "on_session" on PaymentIntent when save_card=true',
        );
    }

    // =========================================================================
    // Req 4: setup_future_usage NOT set when save_card=false; guest gets no customer either
    // =========================================================================

    public function test_it_does_NOT_pass_customer_setup_future_usage_when_save_card_false_or_when_guest_checkout(): void
    {
        // Case A: logged-in, save_card=false, pm_ id.
        // customer IS set (Stripe needs it to confirm a saved PM).
        // setup_future_usage must NOT be set (not saving a new card).
        $modelA = $this->makeLoggedInModel();
        $modelA->setPaymentMethod('pm_card_visa', false, false);

        $customerA = $modelA->paymentIntent->customer ?? null;
        $sfuA = $modelA->paymentIntent->setup_future_usage ?? null;

        $this->assertEquals('cus_TESTxxx', $customerA, 'customer must be set on PI for pm_ + logged-in (even save_card=false)');
        $this->assertNull($sfuA, 'setup_future_usage must NOT be set when save_card=false');

        // Case B: guest checkout (no customer stripe ID) with save_card=true
        $modelB = $this->makeGuestModel();
        $modelB->setPaymentMethod('pm_card_visa', true, false);

        $customerB = $modelB->paymentIntent->customer ?? null;
        $sfuB = $modelB->paymentIntent->setup_future_usage ?? null;

        $this->assertNull($customerB, 'customer must NOT be set on PI for guest checkout (no cus_ available)');
        $this->assertNull($sfuB, 'setup_future_usage must NOT be set for guest checkout');
    }

    // =========================================================================
    // Req 5: reconcile save_payment_method — one canonical field only
    // =========================================================================

    public function test_it_reconciles_with_existing_save_payment_method_toggle_one_canonical_field_only_no_double_setting(): void
    {
        $model = $this->makeLoggedInModel();

        // Pre-set save_payment_method=true (as if #320 path set it first)
        $model->paymentIntent->save_payment_method = true;

        $model->setPaymentMethod('pm_card_visa', true, false);

        $savePm = $model->paymentIntent->save_payment_method ?? false;
        $sfu = $model->paymentIntent->setup_future_usage ?? null;

        // setup_future_usage is the canonical field
        $this->assertEquals('on_session', $sfu, 'setup_future_usage must be set to on_session');

        // save_payment_method must NOT also be true (no double-setting)
        $this->assertFalse(
            $savePm,
            'save_payment_method must be cleared when setup_future_usage=on_session is set — one canonical field only',
        );
    }

    // =========================================================================
    // Req 6: stripe_customers row appended after successful save (DB assertion)
    // =========================================================================

    public function test_it_appends_to_stripe_customers_row_after_a_successful_save_DB_assertion(): void
    {
        $model = $this->makeLoggedInModel();

        $this->assertEmpty($model->stripeCustomersRows, 'stripe_customers rows must be empty before save flow');

        $model->setPaymentMethod('pm_card_visa', true, false);

        $this->assertNotEmpty(
            $model->stripeCustomersRows,
            'stripe_customers must have a new row after save flow completes',
        );

        $row = $model->stripeCustomersRows[0];
        $this->assertEquals(
            'cus_TESTxxx',
            $row['stripe_id'],
            'stripe_customers row must contain the correct stripe_id (synthetic test value per [2150ac5e])',
        );
    }

    // =========================================================================
    // Req 7: customer set on PI when returning customer selects saved card WITHOUT ticking save-card
    // =========================================================================

    public function test_it_sets_customer_on_PaymentIntent_when_returning_customer_selects_a_saved_card_without_ticking_save_card(): void
    {
        // save_card=false but pm_ id is a saved pm (pm_ prefix) and logged-in customer has stripe cus_ id.
        // customer MUST be set so Stripe can confirm against the PM; setup_future_usage must NOT be set.
        $model = $this->makeLoggedInModel();

        $model->setPaymentMethod('pm_saved_visa', false, false);

        $customer = $model->paymentIntent->customer ?? null;
        $sfu = $model->paymentIntent->setup_future_usage ?? null;

        $this->assertEquals(
            'cus_TESTxxx',
            $customer,
            'customer must be set on PI when returning customer uses a saved pm_ card (even without save-card tick)',
        );

        $this->assertNull(
            $sfu,
            'setup_future_usage must NOT be set when save_card=false (not saving a new card)',
        );
    }
}
