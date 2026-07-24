<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\CartSwap;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class ValidatorTest extends AbstractUptacticsTestCase
{
    private function makeRequest(array $params, array &$setParamCalls): \Mage_Core_Controller_Request_Http
    {
        $request = $this->getMockBuilder(\Mage_Core_Controller_Request_Http::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getParam', 'setParam'])
            ->getMock();
        $request->method('getParam')
            ->willReturnCallback(function ($key, $default = null) use (&$params) {
                return array_key_exists($key, $params) ? $params[$key] : $default;
            });
        $request->method('setParam')
            ->willReturnCallback(function ($key, $value) use (&$setParamCalls) {
                $setParamCalls[$key] = $value;
            });
        return $request;
    }

    private function makeQuoteStub(): \Mage_Sales_Model_Quote
    {
        return $this->getMockBuilder(\Mage_Sales_Model_Quote::class)
            ->disableOriginalConstructor()
            ->getMock();
    }

    private function makeRule(
        int $id,
        string $parentSku,
        string $accessorySku,
        ?string $shippingLabel,
        string $replacementSku
    ): object {
        return new class($id, $parentSku, $accessorySku, $shippingLabel, $replacementSku) {
            private int $id;
            private string $parentSku;
            private string $accessorySku;
            private ?string $shippingLabel;
            private string $replacementSku;

            public function __construct(
                int $id,
                string $parentSku,
                string $accessorySku,
                ?string $shippingLabel,
                string $replacementSku
            ) {
                $this->id = $id;
                $this->parentSku = $parentSku;
                $this->accessorySku = $accessorySku;
                $this->shippingLabel = $shippingLabel;
                $this->replacementSku = $replacementSku;
            }

            public function getId(): int { return $this->id; }
            public function getParentSku(): string { return $this->parentSku; }
            public function getAccessorySku(): string { return $this->accessorySku; }
            public function getShippingOptionLabel(): ?string { return $this->shippingLabel; }
            public function getReplacementSku(): string { return $this->replacementSku; }
            // No customer message in these fixtures → _addSwapMessage() no-ops.
            public function getData($key = '', $index = null) { return null; }
        };
    }

    private function makeValidator(
        array $rules,
        ?int $replacementId,
        bool $isAvailable,
        array $parentSkuMap = [],
        array $accessorySkuMap = [],
        callable $shippingLabelResolver = null
    ): \Uptactics_CartSwap_Model_Rule_Validator {
        $loadedRulesMap = [];
        foreach ($rules as $rule) {
            $loadedRulesMap[$rule->getId()] = $rule;
        }

        return new class(
            $rules,
            $loadedRulesMap,
            $replacementId,
            $isAvailable,
            $parentSkuMap,
            $accessorySkuMap,
            $shippingLabelResolver
        ) extends \Uptactics_CartSwap_Model_Rule_Validator {
            private array $rules;
            private array $loadedRulesMap;
            private ?int $replacementProductId;
            private bool $isAvailable;
            private array $parentSkuMap;
            private array $accessorySkuMap;
            /** @var callable|null */
            private $shippingLabelResolver;

            public function __construct(
                array $rules,
                array $loadedRulesMap,
                ?int $replacementProductId,
                bool $isAvailable,
                array $parentSkuMap,
                array $accessorySkuMap,
                $shippingLabelResolver
            ) {
                $this->rules = $rules;
                $this->loadedRulesMap = $loadedRulesMap;
                $this->replacementProductId = $replacementProductId;
                $this->isAvailable = $isAvailable;
                $this->parentSkuMap = $parentSkuMap;
                $this->accessorySkuMap = $accessorySkuMap;
                $this->shippingLabelResolver = $shippingLabelResolver;
            }

            protected function _getRuleCollection($websiteId) { return $this->rules; }
            protected function _loadRule($ruleId) { return $this->loadedRulesMap[$ruleId] ?? null; }
            protected function _resolveReplacementSku($sku) { return $this->replacementProductId; }
            protected function _isProductAvailable($productId) { return $this->isAvailable; }

            protected function _resolveParentSku(int $productId): ?string
            {
                return $this->parentSkuMap[$productId] ?? null;
            }

            protected function _resolveAccessorySkus(array $productIds): array
            {
                $skus = [];
                foreach ($productIds as $id) {
                    if (isset($this->accessorySkuMap[$id])) {
                        $skus[] = $this->accessorySkuMap[$id];
                    }
                }
                return $skus;
            }

            protected function _resolveShippingOptionLabel(int $parentProductId, array $optionsPost): ?string
            {
                if ($this->shippingLabelResolver !== null) {
                    return ($this->shippingLabelResolver)($parentProductId, $optionsPost);
                }
                return null;
            }
        };
    }

    // -------------------------------------------------------------------------

    public function test_it_leaves_the_request_unchanged_when_no_rule_has_a_matching_parent_sku(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'qty' => 1], $setParamCalls);
        $rule = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', null, 'REPL-001');

        $this->makeValidator(
            [$rule],
            999,
            true,
            [10 => 'DIFFERENT-PARENT'],
            []
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls, 'request must not be modified when parent_sku does not match');
    }

    public function test_it_matches_example_A_tank_X2638091_stand_X4060014_48_Hours_shipping_rewrites_to_replacement(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(
            [
                'product' => 100,
                'related_product' => '200',
                'qty' => 1,
                'options' => [5 => 11],
            ],
            $setParamCalls
        );

        $rule = $this->makeRule(1, 'X2638091', 'X4060014', 'Ship in 48 Hours', 'REPL-A');

        $this->makeValidator(
            [$rule],
            777,
            true,
            [100 => 'X2638091'],
            [200 => 'X4060014'],
            fn($parentId, $options) => 'Ship in 48 Hours'
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertSame(777, $setParamCalls['product'] ?? null);
        $this->assertSame('', $setParamCalls['related_product'] ?? null);
    }

    public function test_it_matches_example_B_tank_X1936370_stand_X4060014_rewrites_to_replacement_when_rule_shipping_option_label_is_NULL(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(
            [
                'product' => 101,
                'related_product' => '200',
                'qty' => 2,
            ],
            $setParamCalls
        );

        $rule = $this->makeRule(2, 'X1936370', 'X4060014', null, 'REPL-B');

        $this->makeValidator(
            [$rule],
            888,
            true,
            [101 => 'X1936370'],
            [200 => 'X4060014']
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertSame(888, $setParamCalls['product'] ?? null);
        $this->assertSame('', $setParamCalls['related_product'] ?? null);
    }

    public function test_it_matches_example_C_tank_X3650978_band_X6143462_48_Hours_shipping_rewrites_to_replacement(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(
            [
                'product' => 102,
                'related_product' => '300',
                'qty' => 1,
                'options' => [7 => 22],
            ],
            $setParamCalls
        );

        $rule = $this->makeRule(3, 'X3650978', 'X6143462', 'Ship in 48 Hours', 'REPL-C');

        $this->makeValidator(
            [$rule],
            999,
            true,
            [102 => 'X3650978'],
            [300 => 'X6143462'],
            fn($parentId, $options) => 'Ship in 48 Hours'
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertSame(999, $setParamCalls['product'] ?? null);
        $this->assertSame('', $setParamCalls['related_product'] ?? null);
    }

    public function test_it_skips_a_rule_whose_parent_sku_does_not_match_the_request_product_SKU(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'related_product' => '20', 'qty' => 1], $setParamCalls);
        $rule = $this->makeRule(1, 'WRONG-PARENT', 'ACC-SKU', null, 'REPL-001');

        $this->makeValidator(
            [$rule],
            777,
            true,
            [10 => 'REAL-PARENT'],
            [20 => 'ACC-SKU']
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls);
    }

    public function test_it_skips_a_rule_whose_accessory_sku_is_not_in_the_request_related_product_SKUs(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'related_product' => '20', 'qty' => 1], $setParamCalls);
        $rule = $this->makeRule(1, 'PARENT-SKU', 'MISSING-ACC', null, 'REPL-001');

        $this->makeValidator(
            [$rule],
            777,
            true,
            [10 => 'PARENT-SKU'],
            [20 => 'OTHER-ACC']
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls);
    }

    public function test_it_skips_a_rule_whose_shipping_option_label_does_not_match_the_submitted_Shipping_option_value(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(
            ['product' => 10, 'related_product' => '20', 'qty' => 1, 'options' => [5 => 11]],
            $setParamCalls
        );
        $rule = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', 'Ship in 48 Hours', 'REPL-001');

        $this->makeValidator(
            [$rule],
            777,
            true,
            [10 => 'PARENT-SKU'],
            [20 => 'ACC-SKU'],
            fn($parentId, $options) => 'Standard Shipping'
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls);
    }

    public function test_it_does_NOT_filter_on_shipping_label_when_rule_shipping_option_label_is_NULL(): void
    {
        // A NULL rule label imposes no shipping filter: the swap must fire no
        // matter what shipping the customer picked. (The validator may still read
        // the submitted label afterward to carry it onto the replacement, but
        // that read must not gate the match.)
        $setParamCalls = [];
        $request = $this->makeRequest(
            ['product' => 10, 'related_product' => '20', 'qty' => 1],
            $setParamCalls
        );
        $rule = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', null, 'REPL-001');

        $this->makeValidator(
            [$rule],
            777,
            true,
            [10 => 'PARENT-SKU'],
            [20 => 'ACC-SKU'],
            fn($parentId, $options) => 'SomeLabel'
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertSame(777, $setParamCalls['product'] ?? null, 'null-label rule must still swap regardless of submitted shipping');
        $this->assertSame('', $setParamCalls['related_product'] ?? null);
    }

    public function test_it_silently_continues_when_replacement_sku_cannot_be_resolved_to_a_product(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'related_product' => '20', 'qty' => 1], $setParamCalls);
        $rule = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', null, 'NONEXISTENT');

        $this->makeValidator(
            [$rule],
            null,
            true,
            [10 => 'PARENT-SKU'],
            [20 => 'ACC-SKU']
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls);
    }

    public function test_it_silently_continues_when_replacement_product_is_out_of_stock(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'related_product' => '20', 'qty' => 1], $setParamCalls);
        $rule = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', null, 'OOS-SKU');

        $this->makeValidator(
            [$rule],
            999,
            false,
            [10 => 'PARENT-SKU'],
            [20 => 'ACC-SKU']
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls);
    }

    public function test_it_applies_only_the_first_matching_rule_sorted_by_sort_order_ASC(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'related_product' => '20', 'qty' => 1], $setParamCalls);

        $rule1 = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', null, 'REPL-FIRST');
        $rule2 = $this->makeRule(2, 'PARENT-SKU', 'ACC-SKU', null, 'REPL-SECOND');

        $loadedRulesMap = [1 => $rule1, 2 => $rule2];

        $validator = new class([$rule1, $rule2], $loadedRulesMap) extends \Uptactics_CartSwap_Model_Rule_Validator {
            private array $rules;
            private array $loadedRulesMap;
            public function __construct(array $rules, array $loadedRulesMap)
            {
                $this->rules = $rules;
                $this->loadedRulesMap = $loadedRulesMap;
            }
            protected function _getRuleCollection($websiteId) { return $this->rules; }
            protected function _loadRule($ruleId) { return $this->loadedRulesMap[$ruleId] ?? null; }
            protected function _resolveReplacementSku($sku) { return $sku === 'REPL-FIRST' ? 111 : 222; }
            protected function _isProductAvailable($productId) { return true; }
            protected function _resolveParentSku(int $productId): ?string { return 'PARENT-SKU'; }
            protected function _resolveAccessorySkus(array $productIds): array { return ['ACC-SKU']; }
            protected function _resolveShippingOptionLabel(int $parentProductId, array $optionsPost): ?string { return null; }
        };

        $validator->process($request, $this->makeQuoteStub(), 1);

        $this->assertSame(111, $setParamCalls['product'] ?? null, 'First rule in collection wins');
    }

    public function test_it_never_calls_removeItem_or_save_on_the_quote(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'related_product' => '20', 'qty' => 1], $setParamCalls);

        $quote = $this->getMockBuilder(\Mage_Sales_Model_Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['removeItem', 'save'])
            ->getMock();
        $quote->expects($this->never())->method('removeItem');
        $quote->expects($this->never())->method('save');

        $rule = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', null, 'REPL-001');

        $this->makeValidator(
            [$rule],
            777,
            true,
            [10 => 'PARENT-SKU'],
            [20 => 'ACC-SKU']
        )->process($request, $quote, 1);

        $this->assertSame(777, $setParamCalls['product'] ?? null);
    }

    public function test_it_logs_caught_exceptions_to_uptactics_cartswap_log(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'qty' => 1], $setParamCalls);

        $validator = new class extends \Uptactics_CartSwap_Model_Rule_Validator {
            protected function _resolveParentSku(int $productId): ?string { return 'SOME-SKU'; }
            protected function _resolveAccessorySkus(array $productIds): array { return []; }
            protected function _getRuleCollection($websiteId)
            {
                throw new \RuntimeException('test_exception_for_log');
            }
        };

        $logFile = \Mage::getBaseDir('var') . '/log/uptactics_cartswap.log';
        if (file_exists($logFile)) {
            file_put_contents($logFile, '');
        }

        $validator->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls);
        $this->assertFileExists($logFile);
        $this->assertStringContainsString('test_exception_for_log', file_get_contents($logFile));
    }

    public function test_it_preserves_the_incoming_qty_when_rewriting_the_request_to_the_replacement_product(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'related_product' => '20', 'qty' => 5], $setParamCalls);
        $rule = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', null, 'REPL-001');

        $this->makeValidator(
            [$rule],
            777,
            true,
            [10 => 'PARENT-SKU'],
            [20 => 'ACC-SKU']
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertSame(5, $setParamCalls['qty'] ?? null, 'qty must be preserved');
    }

    public function test_it_clears_related_product_to_empty_string_on_match_not_null_so_isset_checks_pass(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'related_product' => '20', 'qty' => 1], $setParamCalls);
        $rule = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', null, 'REPL-001');

        $this->makeValidator(
            [$rule],
            777,
            true,
            [10 => 'PARENT-SKU'],
            [20 => 'ACC-SKU']
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertArrayHasKey('related_product', $setParamCalls);
        $this->assertSame('', $setParamCalls['related_product'], 'related_product must be empty string, not null');
    }

    public function test_it_skips_a_rule_that_requires_shipping_option_label_when_the_parent_product_has_no_Shipping_custom_option_resolver_returns_null(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(
            ['product' => 10, 'related_product' => '20', 'qty' => 1, 'options' => [5 => 11]],
            $setParamCalls
        );
        $rule = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', 'Ship in 48 Hours', 'REPL-001');

        // Resolver returns null (no Shipping custom option on parent)
        $this->makeValidator(
            [$rule],
            777,
            true,
            [10 => 'PARENT-SKU'],
            [20 => 'ACC-SKU'],
            fn($parentId, $options) => null
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls, 'rule must be skipped when shipping option resolver returns null');
    }

    public function test_it_skips_a_rule_that_requires_shipping_option_label_when_the_submitted_option_type_id_has_no_title_row_for_store_0_resolver_returns_null(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(
            ['product' => 10, 'related_product' => '20', 'qty' => 1, 'options' => [5 => 99]],
            $setParamCalls
        );
        $rule = $this->makeRule(1, 'PARENT-SKU', 'ACC-SKU', 'Ship in 48 Hours', 'REPL-001');

        // Resolver returns null (option_type_id 99 has no title row)
        $this->makeValidator(
            [$rule],
            777,
            true,
            [10 => 'PARENT-SKU'],
            [20 => 'ACC-SKU'],
            fn($parentId, $options) => null
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls, 'rule must be skipped when submitted option type has no title');
    }

    public function test_it_does_not_match_when_accessory_sku_is_provided_as_the_parent_product_request_product_equals_accessory_id_no_related_product(): void
    {
        $setParamCalls = [];
        // product=200 is the accessory ID, no related_product
        $request = $this->makeRequest(['product' => 200, 'qty' => 1], $setParamCalls);
        // Rule expects parent_sku=X2638091, accessory_sku=X4060014
        $rule = $this->makeRule(1, 'X2638091', 'X4060014', null, 'REPL-001');

        $this->makeValidator(
            [$rule],
            777,
            true,
            [200 => 'X4060014'],   // product 200 resolves to accessory SKU
            []
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls, 'must not match when product param is the accessory, not the parent');
    }

    public function test_it_compares_parent_sku_and_accessory_sku_case_sensitively_lowercase_x4060014_must_NOT_match_rule_accessory_sku_equals_X4060014(): void
    {
        $setParamCalls = [];
        $request = $this->makeRequest(['product' => 10, 'related_product' => '20', 'qty' => 1], $setParamCalls);
        $rule = $this->makeRule(1, 'X2638091', 'X4060014', null, 'REPL-001');

        $this->makeValidator(
            [$rule],
            777,
            true,
            [10 => 'X2638091'],
            [20 => 'x4060014']   // lowercase — should NOT match
        )->process($request, $this->makeQuoteStub(), 1);

        $this->assertEmpty($setParamCalls, 'SKU comparison must be case-sensitive');
    }
}
