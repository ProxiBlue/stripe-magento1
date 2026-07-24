<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\StripeTerminal;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class HelperDataTest extends AbstractUptacticsTestCase
{
    private const PAYMENT_LINK_URL_PATH = 'stripeterminal/general/payment_link_url';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once static::$rootDir . 'app/code/local/Uptactics/StripeTerminal/Helper/Data.php';
    }

    private function helper(): \Uptactics_StripeTerminal_Helper_Data
    {
        return new \Uptactics_StripeTerminal_Helper_Data();
    }

    private function setConfig(string $path, string $value): void
    {
        $storeCode = \Mage::app()->getStore()->getCode();
        \Mage::app()->getConfig()->setNode('stores/' . $storeCode . '/' . $path, $value);
        $store = \Mage::app()->getStore();
        $ref = new \ReflectionProperty(\Mage_Core_Model_Store::class, '_configCache');
        $ref->setAccessible(true);
        $cache = $ref->getValue($store) ?? [];
        unset($cache[$path]);
        $ref->setValue($store, $cache);
    }

    public function test_it_returns_the_configured_payment_link_url_from_store_config(): void
    {
        $this->setConfig(self::PAYMENT_LINK_URL_PATH, 'https://buy.stripe.com/test_123');
        $this->assertSame('https://buy.stripe.com/test_123', $this->helper()->getPaymentLinkUrl());
    }

    public function test_it_trims_whitespace_from_the_configured_payment_link_url(): void
    {
        $this->setConfig(self::PAYMENT_LINK_URL_PATH, '  https://buy.stripe.com/abc  ');
        $this->assertSame('https://buy.stripe.com/abc', $this->helper()->getPaymentLinkUrl());
    }

    public function test_it_reports_configured_when_a_https_payment_link_url_is_set(): void
    {
        $this->setConfig(self::PAYMENT_LINK_URL_PATH, 'https://buy.stripe.com/abc');
        $this->assertTrue($this->helper()->isConfigured());
    }

    public function test_it_reports_not_configured_when_payment_link_url_is_empty(): void
    {
        $this->setConfig(self::PAYMENT_LINK_URL_PATH, '');
        $this->assertFalse($this->helper()->isConfigured());
    }

    public function test_it_reports_not_configured_when_payment_link_url_is_not_https(): void
    {
        $this->setConfig(self::PAYMENT_LINK_URL_PATH, 'javascript:alert(1)');
        $this->assertFalse($this->helper()->isConfigured());
    }
}
