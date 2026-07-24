<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\StripeTerminal;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class TerminalBlockTest extends AbstractUptacticsTestCase
{
    private static string $blockFile = '';
    private static string $helperFile = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$helperFile = static::$rootDir . 'app/code/local/Uptactics/StripeTerminal/Helper/Data.php';
        self::$blockFile = static::$rootDir . 'app/code/local/Uptactics/StripeTerminal/Block/Adminhtml/Terminal.php';
        if (!class_exists('Uptactics_StripeTerminal_Helper_Data')) {
            require_once self::$helperFile;
        }
        if (!class_exists('Uptactics_StripeTerminal_Block_Adminhtml_Terminal')) {
            require_once self::$blockFile;
        }
    }

    private function makeBlock(string $paymentLinkUrl): \Uptactics_StripeTerminal_Block_Adminhtml_Terminal
    {
        $block = new \Uptactics_StripeTerminal_Block_Adminhtml_Terminal();
        $block->setPaymentLinkUrl($paymentLinkUrl);
        return $block;
    }

    public function test_it_renders_an_iframe_pointing_at_the_payment_link_when_configured(): void
    {
        $block = $this->makeBlock('https://buy.stripe.com/abc123');
        $html = $block->getTerminalHtml();
        $this->assertStringContainsString('<iframe', $html);
        $this->assertStringContainsString('src="https://buy.stripe.com/abc123"', $html);
    }

    public function test_it_renders_an_open_in_new_tab_link_to_the_payment_link_when_configured(): void
    {
        $block = $this->makeBlock('https://buy.stripe.com/abc123');
        $html = $block->getTerminalHtml();
        $this->assertStringContainsString('href="https://buy.stripe.com/abc123"', $html);
        $this->assertStringContainsString('target="_blank"', $html);
    }

    public function test_it_escapes_the_payment_link_url_rendered_into_the_page(): void
    {
        $block = $this->makeBlock('https://buy.stripe.com/"><script>x');
        $html = $block->getTerminalHtml();
        $this->assertStringNotContainsString('"><script>', $html);
        $this->assertStringContainsString('&quot;&gt;&lt;script&gt;', $html);
    }

    public function test_it_renders_a_configuration_notice_and_no_iframe_when_not_configured(): void
    {
        $block = $this->makeBlock('');
        $html = $block->getTerminalHtml();
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringContainsString('System &gt; Configuration', $html);
    }

    public function test_it_renders_a_configuration_notice_when_the_url_is_not_https(): void
    {
        $block = $this->makeBlock('javascript:alert(1)');
        $html = $block->getTerminalHtml();
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringContainsString('System &gt; Configuration', $html);
    }
}
