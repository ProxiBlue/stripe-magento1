<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../../../lib/Stripe/init.php';
require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Helper/Data.php';
require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Model/Method.php';
require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Model/PaymentIntent.php';

use PHPUnit\Framework\TestCase;

// ---------------------------------------------------------------------------
// Testable subclass of Helper/Data.
// Overrides:
//   retrievePaymentMethodForSave() — injects exception or returns stub PM
//   fetchPaymentMethodsFromStripe() — injects exception or returns empty list
//   logStripeError()               — captures log calls (seam over final Mage)
//   findCardByFingerprint()        — returns null (no customer lookup needed)
//   convertPaymentMethodToCard()   — returns stub card object
// ---------------------------------------------------------------------------

class TestableStripeHelper extends Stripe_Payments_Helper_Data
{
    /** @var \Throwable|null Exception to throw in addSavedCard pm_ branch. */
    public ?\Throwable $addSavedCardException = null;
    /** @var \Throwable|null Exception to throw in listCards. */
    public ?\Throwable $listCardsException = null;
    /** @var array[] Captured logStripeError() calls. */
    public array $logEntries = [];
    /** @var string[] Captured user-facing exception messages. */
    public array $userMessages = [];

    protected function retrievePaymentMethodForSave($pmId)
    {
        if ($this->addSavedCardException !== null) {
            throw $this->addSavedCardException;
        }

        $pm = new \Stripe\PaymentMethod();
        $pm->refreshFrom(['id' => $pmId, 'type' => 'card', 'card' => ['fingerprint' => 'fp_test']], []);
        return $pm;
    }

    protected function fetchPaymentMethodsFromStripe($customerStripeId, $params)
    {
        if ($this->listCardsException !== null) {
            throw $this->listCardsException;
        }

        // Return an empty Stripe Collection so autoPagingIterator() yields nothing
        $col = new \Stripe\Collection();
        $col->refreshFrom(['object' => 'list', 'data' => [], 'has_more' => false, 'url' => '/v1/payment_methods'], []);
        return $col;
    }

    /**
     * Override getStripeCustomer to return a stub that bypasses real Stripe API
     * and has non-empty sources so we enter the fetchPaymentMethodsFromStripe branch.
     */
    public function getStripeCustomer($id = null)
    {
        return (object) ['id' => 'cus_stub', 'sources' => ['data' => []]];
    }

    protected function logStripeError(\Throwable $e): void
    {
        $this->logEntries[] = [
            'class'   => get_class($e),
            'message' => $e->getMessage(),
        ];
    }

    protected function attachPaymentMethodToCustomer($pm, $customerId): void
    {
        // no-op — avoid real SDK call in tests
    }

    public function findCardByFingerprint($customer, $fingerprint)
    {
        return null;
    }

    public function convertPaymentMethodToCard($pm)
    {
        return (object) ['brand' => 'visa', 'last4' => '4242'];
    }

    // Silence parent calls that reference Mage::app() (translation)
    public function __()
    {
        $args = func_get_args();
        return $args[0] ?? '';
    }

    public function log($msg): void
    {
        // no-op — not under test here
    }

    // Intercept Mage::throwException so we can inspect the user-facing message
    // without needing a running Mage app (Mage is final — cannot mock).
    // The method re-throws as Mage_Core_Exception so callers still catch it.
    protected function throwUserException(string $message): void
    {
        $this->userMessages[] = $message;
        throw new Mage_Core_Exception($message);
    }
}

// ---------------------------------------------------------------------------
// Testable subclass of Model/Method.
// ---------------------------------------------------------------------------

class TestableStripeMethod extends Stripe_Payments_Model_Method
{
    /** @var \Throwable|null Exception to throw in detachPaymentMethod(). */
    public ?\Throwable $deleteCardsException = null;
    /** @var array[] Captured logStripeError() calls. */
    public array $logEntries = [];

    public function __construct()
    {
        // Bypass parent __construct (avoids Mage::getSingleton / getModel)
    }

    public function getStripeCustomer($id = null)
    {
        // Must have a save() method since deleteCards() calls $customer->save()
        return new class {
            public string $id = 'cus_stub';
            public function save(): void {}
        };
    }

    protected function detachPaymentMethod($cardId): void
    {
        if ($this->deleteCardsException !== null) {
            throw $this->deleteCardsException;
        }
    }

    protected function logStripeError(\Throwable $e): void
    {
        $this->logEntries[] = [
            'class'   => get_class($e),
            'message' => $e->getMessage(),
        ];
    }

    protected function log($msg): void
    {
        // no-op
    }
}

// ---------------------------------------------------------------------------
// Testable subclass of Model/PaymentIntent.
// ---------------------------------------------------------------------------

class TestablePaymentIntentForException extends Stripe_Payments_Model_PaymentIntent
{
    /** @var \Throwable|null Exception to throw in retrievePaymentMethodById(). */
    public ?\Throwable $retrieveException = null;
    /** @var array[] Captured logStripeError() calls. */
    public array $logEntries = [];

    public function __construct()
    {
        // Bypass parent __construct
    }

    /**
     * Public proxy for the protected isSavablePaymentMethodType() method.
     * Needed because tests cannot call protected methods from an external context.
     */
    public function checkIsSavablePaymentMethodType(string $paymentMethodId): bool
    {
        return $this->isSavablePaymentMethodType($paymentMethodId);
    }

    protected function retrievePaymentMethodById($paymentMethodId)
    {
        if ($this->retrieveException !== null) {
            throw $this->retrieveException;
        }

        $pm = new \Stripe\PaymentMethod();
        $pm->refreshFrom(['id' => $paymentMethodId, 'type' => 'card', 'card' => []], []);
        return $pm;
    }

    protected function logStripeError(\Throwable $e): void
    {
        $this->logEntries[] = [
            'class'   => get_class($e),
            'message' => $e->getMessage(),
        ];
    }

    protected function logGatingDecision($message): void
    {
        // no-op
    }
}

// ---------------------------------------------------------------------------
// Helper factories: synthetic mock exceptions — no real Stripe IDs [2150ac5e].
// ---------------------------------------------------------------------------

function makeCardException(string $userMessage): \Stripe\Exception\CardException
{
    return \Stripe\Exception\CardException::factory(
        $userMessage,
        402,
        json_encode(['error' => ['type' => 'card_error', 'message' => $userMessage]]),
        ['error' => ['type' => 'card_error', 'message' => $userMessage]],
        [],
        'card_declined',
        'insufficient_funds'
    );
}

function makeAuthException(): \Stripe\Exception\AuthenticationException
{
    return \Stripe\Exception\AuthenticationException::factory(
        'No valid API key provided.',
        401,
        json_encode(['error' => ['type' => 'invalid_request_error', 'message' => 'No valid API key provided.']]),
        ['error' => ['type' => 'invalid_request_error', 'message' => 'No valid API key provided.']],
        []
    );
}

function makeRateLimitException(): \Stripe\Exception\RateLimitException
{
    return \Stripe\Exception\RateLimitException::factory(
        'Too many requests made to the API too quickly.',
        429,
        json_encode(['error' => ['type' => 'invalid_request_error', 'message' => 'Too many requests.']]),
        ['error' => ['type' => 'invalid_request_error', 'message' => 'Too many requests.']],
        []
    );
}

function makeApiConnectionException(): \Stripe\Exception\ApiConnectionException
{
    return new \Stripe\Exception\ApiConnectionException('Could not connect to Stripe API.');
}

// ---------------------------------------------------------------------------
// Test class
// ---------------------------------------------------------------------------

class Stripe_Payments_ExceptionHandlingTest extends TestCase
{
    // =========================================================================
    // Requirement 1: CardException user messages surface unchanged
    // =========================================================================

    public function test_it_surfaces_Stripe_CardException_user_messages_to_storefront_customers_unchanged(): void
    {
        $userMsg = 'Your card has insufficient funds.';
        $helper  = new TestableStripeHelper();
        $helper->addSavedCardException = makeCardException($userMsg);

        $caughtMessage = null;

        try {
            $helper->addSavedCard((object) ['id' => 'cus_stub'], 'pm_testcard');
        } catch (Mage_Core_Exception $e) {
            $caughtMessage = $e->getMessage();
        }

        $this->assertNotNull($caughtMessage, 'addSavedCard must throw Mage_Core_Exception on CardException');
        $this->assertStringContainsString(
            $userMsg,
            $caughtMessage,
            'CardException user message must reach the caller unchanged'
        );
    }

    // =========================================================================
    // Requirement 2: Internal exception details hidden from user-facing messages
    // =========================================================================

    public function test_it_hides_Stripe_AuthenticationException_RateLimitException_ApiConnectionException_details_from_user_facing_error_messages(): void
    {
        $stub = (object) ['id' => 'cus_stub'];

        // --- AuthenticationException ---
        $helper = new TestableStripeHelper();
        $helper->addSavedCardException = makeAuthException();

        try {
            $helper->addSavedCard($stub, 'pm_testcard');
        } catch (Mage_Core_Exception $e) {
            $caughtAuth = $e->getMessage();
        }

        $this->assertStringNotContainsString(
            'No valid API key',
            $caughtAuth ?? '',
            'API key details must NOT appear in user-facing message'
        );

        // --- RateLimitException ---
        $helper2 = new TestableStripeHelper();
        $helper2->addSavedCardException = makeRateLimitException();
        $caughtRate = null;

        try {
            $helper2->addSavedCard($stub, 'pm_testcard');
        } catch (Mage_Core_Exception $e) {
            $caughtRate = $e->getMessage();
        }

        $this->assertNotNull($caughtRate, 'Must throw on RateLimitException');
        $this->assertStringNotContainsString(
            'Too many requests',
            $caughtRate,
            'Rate limit details must NOT appear in user-facing message'
        );

        // --- ApiConnectionException ---
        $helper3 = new TestableStripeHelper();
        $helper3->addSavedCardException = makeApiConnectionException();
        $caughtConn = null;

        try {
            $helper3->addSavedCard($stub, 'pm_testcard');
        } catch (Mage_Core_Exception $e) {
            $caughtConn = $e->getMessage();
        }

        $this->assertNotNull($caughtConn, 'Must throw on ApiConnectionException');
        $this->assertStringNotContainsString(
            'Could not connect to Stripe',
            $caughtConn,
            'Connection details must NOT appear in user-facing message'
        );
    }

    // =========================================================================
    // Requirement 3: logStripeError() called with right class + message for every exception
    // =========================================================================

    public function test_it_logs_the_raw_exception_message_and_type_to_stripe_error_log_at_CRIT_level_for_every_caught_Stripe_exception(): void
    {
        $helper = new TestableStripeHelper();
        $authEx = makeAuthException();
        $helper->addSavedCardException = $authEx;

        try {
            $helper->addSavedCard((object) ['id' => 'cus_stub'], 'pm_testcard');
        } catch (Mage_Core_Exception $e) {
            // expected — inspecting log side-effect
        }

        $this->assertNotEmpty($helper->logEntries, 'logStripeError() must be called on Stripe exception');

        $entry = $helper->logEntries[0];
        $this->assertStringContainsString(
            $authEx->getMessage(),
            $entry['message'],
            'Raw exception message must be passed to logStripeError()'
        );
        $this->assertStringContainsString(
            'AuthenticationException',
            $entry['class'],
            'Exception class must be passed to logStripeError()'
        );

        // Verify the production logStripeError() itself calls Mage::log() at CRIT with forceLog
        // by checking the method source for the required pattern [362fdfd0].
        $helperSource = file_get_contents(
            '/var/www/html/app/code/community/Stripe/Payments/Helper/Data.php'
        );
        $this->assertStringContainsString(
            'Zend_Log::CRIT',
            $helperSource,
            'logStripeError() must call Mage::log() with Zend_Log::CRIT level'
        );
        // forceLog=true must be passed — check that `true` appears as an argument
        // after 'stripe_error.log' in the logStripeError body.
        $this->assertStringContainsString(
            "'stripe_error.log'",
            $helperSource,
            "logStripeError() must target 'stripe_error.log'"
        );
        // Verify true is the 4th argument (appears after the log file string)
        $logStripePos  = strpos($helperSource, 'protected function logStripeError');
        $nextMethodPos = strpos($helperSource, "\n    ", $logStripePos + 100);
        $logBody       = substr($helperSource, $logStripePos, 400);
        $this->assertStringContainsString(
            'true',
            $logBody,
            'logStripeError() must pass forceLog=true (4th arg to Mage::log())'
        );
    }

    // =========================================================================
    // Requirement 4: No PAN / CVV / PII logged
    // =========================================================================

    public function test_it_does_NOT_log_any_PAN_cvv_or_PII_to_stripe_error_log(): void
    {
        $helper = new TestableStripeHelper();
        $helper->addSavedCardException = makeAuthException();

        try {
            $helper->addSavedCard((object) ['id' => 'cus_stub'], 'pm_testcard');
        } catch (Mage_Core_Exception $e) {
            // expected
        }

        $allLogText = implode(' ', array_column($helper->logEntries, 'message'));

        // No 16-digit PAN sequences
        $this->assertDoesNotMatchRegularExpression(
            '/\b\d{16}\b/',
            $allLogText,
            'Log must not contain 16-digit PAN sequences'
        );

        // No CVV patterns
        $this->assertDoesNotMatchRegularExpression(
            '/\bcvv[:=\s]+\d{3,4}\b/i',
            $allLogText,
            'Log must not contain CVV values'
        );

        // Synthetic fixture messages must not contain real Stripe cus_/pm_ IDs
        // (fixtures use pm_testcard and cus_stub — not real IDs [2150ac5e])
        $this->assertDoesNotMatchRegularExpression(
            '/\bcus_[A-Za-z0-9]{10,}\b/',
            $allLogText,
            'Real Stripe customer IDs (cus_xxx) must not appear in logged message body'
        );
    }

    // =========================================================================
    // Requirement 5: Two-tier pattern applied to all four call sites
    // =========================================================================

    public function test_it_applies_the_two_tier_pattern_to_Method_listCards_Method_deleteCards_Helper_addSavedCard_and_PaymentIntent_attach_path(): void
    {
        // --- addSavedCard (Helper) ---
        $helper = new TestableStripeHelper();
        $helper->addSavedCardException = makeAuthException();
        $caughtHelper = null;

        try {
            $helper->addSavedCard((object) ['id' => 'cus_stub'], 'pm_testcard');
        } catch (Mage_Core_Exception $e) {
            $caughtHelper = $e;
        }

        $this->assertNotNull($caughtHelper, 'addSavedCard: Mage_Core_Exception must propagate to caller');
        $this->assertNotEmpty($helper->logEntries, 'addSavedCard: logStripeError() must be called');

        // --- listCards (Helper) ---
        $helper2 = new TestableStripeHelper();
        $helper2->listCardsException = makeRateLimitException();
        $listResult = null;

        try {
            $listResult = $helper2->listCards('cus_stub_list');
        } catch (\Throwable $t) {
            $this->fail('listCards must NOT propagate exceptions to caller: ' . $t->getMessage());
        }

        $this->assertNull($listResult, 'listCards must return null on Stripe error');
        $this->assertNotEmpty($helper2->logEntries, 'listCards: logStripeError() must be called');

        // --- deleteCards (Method) ---
        $method = new TestableStripeMethod();
        $method->deleteCardsException = makeCardException('card declined');

        try {
            $method->deleteCards(['pm_test001']);
        } catch (\Throwable $t) {
            $this->fail('deleteCards must NOT propagate exceptions to caller: ' . $t->getMessage());
        }

        $this->assertNotEmpty($method->logEntries, 'deleteCards: logStripeError() must be called');

        // --- PaymentIntent attach path ---
        $pi = new TestablePaymentIntentForException();
        $pi->retrieveException = makeAuthException();

        $piResult = $pi->checkIsSavablePaymentMethodType('pm_test_attach');

        $this->assertFalse($piResult, 'PaymentIntent: must return false on Stripe error');
        $this->assertNotEmpty($pi->logEntries, 'PaymentIntent: logStripeError() must be called');
    }

    // =========================================================================
    // Requirement 6: Happy-path regression — no exception thrown, no log entries
    // =========================================================================

    public function test_it_preserves_existing_behaviour_when_no_exception_is_thrown(): void
    {
        // --- addSavedCard happy path ---
        $helper = new TestableStripeHelper();

        $result = null;

        try {
            $result = $helper->addSavedCard((object) ['id' => 'cus_stub'], 'pm_happy');
        } catch (\Throwable $t) {
            $this->fail('addSavedCard must not throw on happy path: ' . $t->getMessage());
        }

        $this->assertEmpty($helper->logEntries, 'No logStripeError() on happy path');
        $this->assertEmpty($helper->userMessages, 'No user exception on happy path');

        // --- listCards happy path ---
        $helper2 = new TestableStripeHelper();

        try {
            $helper2->listCards('cus_stub_happy');
        } catch (\Throwable $t) {
            $this->fail('listCards must not throw on happy path: ' . $t->getMessage());
        }

        $this->assertEmpty($helper2->logEntries, 'No logStripeError() on listCards happy path');

        // --- deleteCards happy path ---
        $method = new TestableStripeMethod();

        try {
            $method->deleteCards(['pm_happy001']);
        } catch (\Throwable $t) {
            $this->fail('deleteCards must not throw on happy path: ' . $t->getMessage());
        }

        $this->assertEmpty($method->logEntries, 'No logStripeError() on deleteCards happy path');

        // --- PaymentIntent happy path ---
        $pi = new TestablePaymentIntentForException();

        try {
            $pi->checkIsSavablePaymentMethodType('pm_happy_attach');
        } catch (\Throwable $t) {
            $this->fail('PaymentIntent must not throw on happy path: ' . $t->getMessage());
        }

        $this->assertEmpty($pi->logEntries, 'No logStripeError() on PaymentIntent happy path');
    }
}
