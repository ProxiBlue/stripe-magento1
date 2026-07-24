<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../../../lib/Stripe/init.php';
require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Model/Method.php';

use PHPUnit\Framework\TestCase;

/**
 * Ownership guard tests for Method::detachPaymentMethod.
 *
 * Verifies IDOR fix: pm_ detach must verify PM belongs to the
 * session customer before calling ->detach().
 *
 * The testable subclass intercepts the Stripe SDK retrieve call via
 * retrieveStripePaymentMethod() so no real API key is needed.
 */

// ---------------------------------------------------------------------------
// Stubs
// ---------------------------------------------------------------------------

class DetachMockHelper
{
    private string $sessionCustomerId;

    public function __construct(string $sessionCustomerId)
    {
        $this->sessionCustomerId = $sessionCustomerId;
    }

    public function __($str) { return $str; }
    public function isConfigured(): bool { return false; }
    public function getCustomerStripeId(): string { return $this->sessionCustomerId; }
}

class DetachMockStripeCustomer
{
    public string $id;
    public function __construct(string $id) { $this->id = $id; }
    public function save(): void {}
}

class DetachMockPaymentMethod
{
    public string $id;
    public string $customer;
    public bool $detachCalled = false;

    public function __construct(string $pmId, string $customerId)
    {
        $this->id = $pmId;
        $this->customer = $customerId;
    }

    public function detach(): void
    {
        $this->detachCalled = true;
    }
}

/**
 * Testable subclass — bypasses Mage:: statics and Stripe SDK.
 *
 * Overrides retrieveStripePaymentMethod() (the seam added to Method.php
 * by the IDOR fix) so tests control what PM the ownership check sees.
 */
class DetachOwnershipTestableMethod extends Stripe_Payments_Model_Method
{
    public DetachMockStripeCustomer $mockCustomer;
    public ?DetachMockPaymentMethod $mockPM = null;
    public array $loggedErrors = [];

    public function __construct(string $sessionCustomerId)
    {
        // Bypass parent __construct (hits Mage::)
        $this->helper = new DetachMockHelper($sessionCustomerId);
        $this->mockCustomer = new DetachMockStripeCustomer($sessionCustomerId);
    }

    public function getStripeCustomer($id = null): DetachMockStripeCustomer
    {
        return $this->mockCustomer;
    }

    // Seam injected by the IDOR fix in production code.
    // Return type omitted — PHP 7.4 covariance requires exact match with parent.
    protected function retrieveStripePaymentMethod(string $cardId)
    {
        return $this->mockPM;
    }

    // Expose protected method for testing
    public function callDetachPaymentMethod(string $cardId): void
    {
        $this->detachPaymentMethod($cardId);
    }

    protected function logStripeError(\Throwable $e): void
    {
        $this->loggedErrors[] = $e->getMessage();
    }
}

// ---------------------------------------------------------------------------
// Test class
// ---------------------------------------------------------------------------

class DetachOwnershipTest extends TestCase
{
    private function makeMethod(string $sessionCusId): DetachOwnershipTestableMethod
    {
        return new DetachOwnershipTestableMethod($sessionCusId);
    }

    // =========================================================================
    // Req 1: detach succeeds when PM belongs to session customer
    // =========================================================================

    public function test_it_detaches_pm_when_it_belongs_to_the_session_customer(): void
    {
        $method = $this->makeMethod('cus_SESSION');
        $pm = new DetachMockPaymentMethod('pm_abc', 'cus_SESSION');
        $method->mockPM = $pm;

        $method->callDetachPaymentMethod('pm_abc');

        $this->assertTrue($pm->detachCalled, 'detach() must be called when PM belongs to session customer');
    }

    // =========================================================================
    // Req 2: throws Mage_Core_Exception when PM belongs to a different customer
    // =========================================================================

    public function test_it_throws_Mage_Core_Exception_when_pm_belongs_to_a_different_customer_IDOR_guard(): void
    {
        $method = $this->makeMethod('cus_SESSION');
        $pm = new DetachMockPaymentMethod('pm_other', 'cus_DIFFERENT');
        $method->mockPM = $pm;

        $this->expectException(Mage_Core_Exception::class);

        $method->callDetachPaymentMethod('pm_other');
    }

    // =========================================================================
    // Req 3: user-facing exception message does NOT expose PM id or cus_ ids
    // =========================================================================

    public function test_it_does_NOT_expose_the_mismatch_details_in_the_user_facing_exception_message(): void
    {
        $method = $this->makeMethod('cus_SESSION');
        $pm = new DetachMockPaymentMethod('pm_secret123', 'cus_DIFFERENT');
        $method->mockPM = $pm;

        try {
            $method->callDetachPaymentMethod('pm_secret123');
            $this->fail('Expected Mage_Core_Exception not thrown');
        } catch (Mage_Core_Exception $e) {
            $msg = $e->getMessage();

            $this->assertStringNotContainsString(
                'pm_secret123',
                $msg,
                'User-facing exception must not expose the pm_ id',
            );

            $this->assertStringNotContainsString(
                'cus_DIFFERENT',
                $msg,
                'User-facing exception must not expose the target customer id',
            );

            $this->assertStringNotContainsString(
                'cus_SESSION',
                $msg,
                'User-facing exception must not expose the session customer id',
            );

            $this->assertNotEmpty($msg, 'Exception message must be non-empty');
        }
    }
}
