<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\StripeTerminal;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class ReadmeTest extends AbstractUptacticsTestCase
{
    private static string $readmePath;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::$readmePath = static::$rootDir . 'app/code/local/Uptactics/StripeTerminal/README.md';
    }

    private function contents(): string
    {
        return file_get_contents(static::$readmePath);
    }

    public function test_it_documents_the_module_purpose_and_the_Payments_admin_menu_item(): void
    {
        $this->assertFileExists(static::$readmePath);
        $contents = $this->contents();
        $this->assertStringContainsString('Purpose', $contents);
        $this->assertStringContainsString('Payments', $contents);
    }

    public function test_it_documents_the_System_Configuration_payment_link_url_field(): void
    {
        $contents = $this->contents();
        $this->assertStringContainsString('System > Configuration', $contents);
        $this->assertStringContainsString('payment_link_url', $contents);
    }

    public function test_it_documents_that_values_are_generated_in_the_Stripe_Dashboard_and_not_hardcoded(): void
    {
        $contents = $this->contents();
        $this->assertStringContainsString('Stripe Dashboard', $contents);
        $this->assertStringContainsString('not hardcoded', $contents);
    }

    public function test_it_documents_the_limitation_that_the_Buy_Button_is_buyer_self_checkout_not_a_true_MOTO_virtual_terminal(): void
    {
        $contents = $this->contents();
        $this->assertStringContainsString('MOTO', $contents);
        $this->assertStringContainsString('self-checkout', $contents);
        $this->assertStringContainsString('Limitation', $contents);
    }
}
