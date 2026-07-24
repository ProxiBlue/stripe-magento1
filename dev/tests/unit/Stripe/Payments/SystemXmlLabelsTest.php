<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class SystemXmlLabelsTest extends TestCase
{
    private \SimpleXMLElement $xml;
    private string $xmlPath = '/var/www/html/app/code/community/Stripe/Payments/etc/system.xml';

    protected function setUp(): void
    {
        $this->xml = simplexml_load_file($this->xmlPath);
    }

    private function getField(string $group, string $field): ?\SimpleXMLElement
    {
        $node = $this->xml->sections->payment->groups->{$group}->fields->{$field} ?? null;

        return $node instanceof \SimpleXMLElement ? $node : null;
    }

    private function getGroup(string $group): ?\SimpleXMLElement
    {
        $node = $this->xml->sections->payment->groups->{$group} ?? null;

        return $node instanceof \SimpleXMLElement ? $node : null;
    }

    public function test_apple_pay_checkout_field_label_changes_from_Apple_Pay_to_Wallets_Express_Checkout(): void
    {
        $field = $this->getField('stripe_payments', 'apple_pay_checkout');
        $this->assertNotNull($field, 'apple_pay_checkout field must exist');
        $this->assertEquals('Wallets / Express Checkout', (string) $field->label);
    }

    public function test_apple_pay_checkout_comment_now_mentions_CC_Google_Pay_Apple_Pay_Link_rendered_together(): void
    {
        $field = $this->getField('stripe_payments', 'apple_pay_checkout');
        $this->assertNotNull($field, 'apple_pay_checkout field must exist');
        $comment = strtolower((string) $field->comment);
        $this->assertStringContainsString('google pay', $comment);
        $this->assertStringContainsString('apple pay', $comment);
        $this->assertStringContainsString('link', $comment);
    }

    public function test_apple_pay_location_label_changes_from_Apple_Pay_Button_Location_to_Wallets_Button_Location(): void
    {
        $field = $this->getField('stripe_payments', 'apple_pay_location');
        $this->assertNotNull($field, 'apple_pay_location field must exist');
        $label = (string) $field->label;
        $this->assertNotEquals('Apple Pay Button Location', $label);
        $this->assertStringContainsString('Wallets', $label);
    }

    public function test_apple_pay_location_comment_updates_to_reflect_wallet_button_placement(): void
    {
        $field = $this->getField('stripe_payments', 'apple_pay_location');
        $this->assertNotNull($field, 'apple_pay_location field must exist');
        $comment = strtolower((string) $field->comment);
        $this->assertStringNotContainsString('apple pay button', $comment);
    }

    public function test_stripe_payments_express_section_comment_updates_to_mention_Link(): void
    {
        $group = $this->getGroup('stripe_payments_express');
        $this->assertNotNull($group, 'stripe_payments_express group must exist');
        $comment = strtolower((string) $group->comment);
        $this->assertStringContainsString('link', $comment);
    }

    public function test_XML_node_names_apple_pay_checkout_apple_pay_location_stripe_payments_express_ccsave_are_NOT_renamed(): void
    {
        $applePayCheckout = $this->getField('stripe_payments', 'apple_pay_checkout');
        $this->assertNotNull($applePayCheckout, 'apple_pay_checkout node must still exist');

        $applePayLocation = $this->getField('stripe_payments', 'apple_pay_location');
        $this->assertNotNull($applePayLocation, 'apple_pay_location node must still exist');

        $expressGroup = $this->getGroup('stripe_payments_express');
        $this->assertNotNull($expressGroup, 'stripe_payments_express node must still exist');

        $ccsave = $this->getField('stripe_payments', 'ccsave');
        $this->assertNotNull($ccsave, 'ccsave node must still exist');
    }

    public function test_the_PHP_method_names_isApplePayEnabled_isPaymentRequestButtonEnabled_getApplePayParams_are_NOT_renamed(): void
    {
        $methodFile = '/var/www/html/app/code/community/Stripe/Payments/Model/Method.php';
        $content = file_get_contents($methodFile);

        $this->assertStringContainsString('isApplePayEnabled', $content);
        $this->assertStringContainsString('isPaymentRequestButtonEnabled', $content);
        $this->assertStringContainsString('getApplePayParams', $content);
    }

    public function test_the_config_path_strings_payment_stripe_payments_apple_pay_checkout_and_apple_pay_location_are_unchanged_in_PHP(): void
    {
        $methodFile = '/var/www/html/app/code/community/Stripe/Payments/Model/Method.php';
        $content = file_get_contents($methodFile);

        $this->assertStringContainsString('payment/stripe_payments/apple_pay_checkout', $content);
        $this->assertStringContainsString('payment/stripe_payments/apple_pay_location', $content);
    }

    public function test_the_debug_info_Apple_Pay_string_literal_in_Method_php_is_unchanged(): void
    {
        $methodFile = '/var/www/html/app/code/community/Stripe/Payments/Model/Method.php';
        $content = file_get_contents($methodFile);

        $this->assertStringContainsString('"Apple Pay: "', $content);
    }

    public function test_an_existing_core_config_data_row_for_apple_pay_checkout_still_resolves(): void
    {
        $applePayLocation = $this->getField('stripe_payments', 'apple_pay_location');
        $this->assertNotNull($applePayLocation, 'apple_pay_location must exist');

        $dependsValue = (string) $applePayLocation->depends->apple_pay_checkout;
        $this->assertEquals('1', $dependsValue, '<depends> must still reference apple_pay_checkout with value 1');
    }
}
