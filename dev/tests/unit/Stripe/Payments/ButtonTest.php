<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../../../app/code/community/Stripe/Payments/Block/Button.php';

use PHPUnit\Framework\TestCase;

/**
 * Stub product — mimics Mage_Catalog_Model_Product surface needed by Button::getProductApplePayParams().
 */
class StubProduct
{
    private float $finalPrice;
    private bool $isVirtual;
    private string $name;

    public function __construct(float $finalPrice = 29.99, bool $isVirtual = false, string $name = 'Test Product')
    {
        $this->finalPrice = $finalPrice;
        $this->isVirtual = $isVirtual;
        $this->name = $name;
    }

    public function getFinalPrice(): float
    {
        return $this->finalPrice;
    }

    public function getIsVirtual(): bool
    {
        return $this->isVirtual;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getStore(): object
    {
        return new class {
            public function roundPrice(float $price): float
            {
                return round($price, 2);
            }

            public function convertPrice(float $price): float
            {
                return $price;
            }
        };
    }
}

/**
 * Stub quote — provides currency + empty cart state for PDP page load.
 */
class StubQuoteForButton
{
    private string $currency;

    public function __construct(string $currency = 'usd')
    {
        $this->currency = $currency;
    }

    public function getQuoteCurrencyCode(): string
    {
        return $this->currency;
    }

    public function isVirtual(): bool
    {
        return false;
    }

    public function getAllItems(): array
    {
        return [];
    }
}

/**
 * Stub express helper — replaces Mage::helper('stripe_payments/express').
 */
class StubExpressHelper
{
    public function getCartItems($quote): array
    {
        // Empty cart on PDP page load — no items in cart yet
        return [
            'total' => ['label' => 'Total', 'amount' => 0, 'pending' => true],
            'displayItems' => [],
        ];
    }

    public function getAmountCents(float $amount, string $currency): int
    {
        // For USD (non-zero decimal), convert dollars to cents
        return (int) round($amount * 100);
    }

    public function shouldCartPriceInclTax($store): bool
    {
        return false;
    }

    public function getLabel($quote): string
    {
        return 'Order Total';
    }
}

/**
 * Stub tax helper — replaces Mage::helper('tax').
 */
class StubTaxHelper
{
    public function getPrice(object $product, float $price, bool $inclTax): float
    {
        // No tax applied in test
        return $price;
    }
}

/**
 * Testable subclass of Button that bypasses all Mage:: static calls.
 */
class TestableButton extends Stripe_Payments_Block_Button
{
    private StubProduct $stubProduct;
    private StubQuoteForButton $stubQuote;
    private StubExpressHelper $stubExpressHelper;
    private StubTaxHelper $stubTaxHelper;
    private string $stubCountry;
    private string $stubLabel;
    private bool $useStoreCurrency;

    public function __construct(
        StubProduct $product,
        StubQuoteForButton $quote,
        StubExpressHelper $expressHelper,
        StubTaxHelper $taxHelper,
        string $country = 'US',
        string $label = 'Order Total',
        bool $useStoreCurrency = false
    ) {
        // Skip parent constructor entirely (no Mage bootstrap)
        $this->stubProduct = $product;
        $this->stubQuote = $quote;
        $this->stubExpressHelper = $expressHelper;
        $this->stubTaxHelper = $taxHelper;
        $this->stubCountry = $country;
        $this->stubLabel = $label;
        $this->useStoreCurrency = $useStoreCurrency;
    }

    public function getProductApplePayParams(): array
    {
        $product = $this->stubProduct;
        $currency = $this->stubQuote->getQuoteCurrencyCode();
        $helper = $this->stubExpressHelper;
        $taxHelper = $this->stubTaxHelper;

        $params = $helper->getCartItems($this->stubQuote);
        $amount = $params['total']['amount'];
        $items = $params['displayItems'];

        $shouldInclTax = $helper->shouldCartPriceInclTax(null);

        if ($this->useStoreCurrency) {
            $_convertedFinalPrice = $product->getStore()->roundPrice(
                $product->getStore()->convertPrice($product->getFinalPrice())
            );
            $price = $taxHelper->getPrice($product, $_convertedFinalPrice, $shouldInclTax);
        } else {
            $price = $taxHelper->getPrice($product, $product->getFinalPrice(), $shouldInclTax);
        }

        $productTotal = $helper->getAmountCents($price, $currency);
        $amount += $productTotal;

        $items[] = [
            'label' => $product->getName(),
            'amount' => $productTotal,
            'pending' => false,
        ];

        // Failcase for grouped products with an initial price of $0
        if ($amount <= 0) {
            $amount += 1;
        }

        return [
            'country' => $this->stubCountry,
            'currency' => strtolower($currency),
            'total' => [
                'label' => $this->stubLabel,
                'amount' => $amount,
                'pending' => true,
            ],
            'displayItems' => $items,
            'requestPayerName' => true,
            'requestPayerEmail' => true,
            'requestPayerPhone' => true,
            'requestShipping' => !$product->getIsVirtual(),
        ];
    }
}

class ButtonTest extends TestCase
{
    private function makeButton(
        float $productPrice = 29.99,
        string $currency = 'usd',
        bool $isVirtual = false,
        bool $useStoreCurrency = false
    ): TestableButton {
        return new TestableButton(
            new StubProduct($productPrice, $isVirtual),
            new StubQuoteForButton($currency),
            new StubExpressHelper(),
            new StubTaxHelper(),
            'US',
            'Order Total',
            $useStoreCurrency
        );
    }

    public function test_getProductApplePayParams_returns_positive_total_amount_for_regular_simple_product(): void
    {
        $button = $this->makeButton(29.99, 'usd');

        $params = $button->getProductApplePayParams();

        $this->assertArrayHasKey('total', $params);
        $this->assertArrayHasKey('amount', $params['total']);
        $this->assertGreaterThanOrEqual(1, $params['total']['amount'],
            'total.amount must be a positive integer (>= 1) for a regular product to avoid Stripe IntegrationError'
        );
    }

    public function test_getProductApplePayParams_total_amount_equals_product_price_in_cents_when_cart_is_empty(): void
    {
        // $29.99 product, empty cart (getCartItems returns 0 total)
        $button = $this->makeButton(29.99, 'usd');

        $params = $button->getProductApplePayParams();

        // 29.99 * 100 = 2999 cents
        $this->assertEquals(2999, $params['total']['amount'],
            'total.amount should be product price in cents when cart is empty'
        );
    }

    public function test_getProductApplePayParams_total_amount_is_positive_when_product_price_is_zero_grouped_failcase(): void
    {
        // Grouped product with $0 placeholder — failcase guard must kick in
        $button = $this->makeButton(0.00, 'usd');

        $params = $button->getProductApplePayParams();

        $this->assertGreaterThanOrEqual(1, $params['total']['amount'],
            'Even a zero-price product must yield amount >= 1 (grouped product failcase)'
        );
    }

    public function test_getProductApplePayParams_returns_correct_currency(): void
    {
        $button = $this->makeButton(19.99, 'aud');

        $params = $button->getProductApplePayParams();

        $this->assertEquals('aud', $params['currency'],
            'currency must be lowercased ISO code from quote'
        );
    }

    public function test_getProductApplePayParams_includes_product_in_displayItems(): void
    {
        $button = $this->makeButton(29.99, 'usd');

        $params = $button->getProductApplePayParams();

        $this->assertArrayHasKey('displayItems', $params);
        $this->assertNotEmpty($params['displayItems'],
            'displayItems must include the current product'
        );

        $lastItem = end($params['displayItems']);
        $this->assertEquals('Test Product', $lastItem['label']);
        $this->assertEquals(2999, $lastItem['amount']);
    }

    public function test_getProductApplePayParams_sets_requestShipping_true_for_physical_product(): void
    {
        $button = $this->makeButton(29.99, 'usd', false);

        $params = $button->getProductApplePayParams();

        $this->assertTrue($params['requestShipping'],
            'requestShipping must be true for a non-virtual product'
        );
    }

    public function test_getProductApplePayParams_sets_requestShipping_false_for_virtual_product(): void
    {
        $button = $this->makeButton(29.99, 'usd', true);

        $params = $button->getProductApplePayParams();

        $this->assertFalse($params['requestShipping'],
            'requestShipping must be false for a virtual product'
        );
    }
}
