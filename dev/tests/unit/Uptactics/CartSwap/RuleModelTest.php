<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\CartSwap;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class RuleModelTest extends AbstractUptacticsTestCase
{
    private static \Zend_Db_Adapter_Abstract $write;
    private static string $ruleTable = 'uptactics_cartswap_rule';
    private static string $websiteTable = 'uptactics_cartswap_rule_website';
    private array $ruleIdsToClean = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$write = \Mage::getSingleton('core/resource')->getConnection('core_write');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach ($this->ruleIdsToClean as $ruleId) {
            self::$write->delete(self::$ruleTable, ['rule_id = ?' => $ruleId]);
        }
        $this->ruleIdsToClean = [];
    }

    private function makeRule(array $data = []): \Uptactics_CartSwap_Model_Rule
    {
        $rule = \Mage::getModel('uptactics_cartswap/rule');
        $rule->setData(array_merge([
            'name'            => 'Test Rule',
            'replacement_sku' => 'REPL-001',
            'is_active'       => 1,
            'sort_order'      => 0,
        ], $data));
        $rule->save();
        $this->ruleIdsToClean[] = (int) $rule->getId();
        return $rule;
    }

    public function test_it_confirms_Uptactics_CartSwap_Model_Rule_extends_Mage_Core_Model_Abstract_NOT_Mage_Rule_Model_Abstract(): void
    {
        $rule = \Mage::getModel('uptactics_cartswap/rule');
        $this->assertInstanceOf(\Mage_Core_Model_Abstract::class, $rule);
        $this->assertNotInstanceOf(
            \Mage_Rule_Model_Abstract::class,
            $rule,
            'Rule must NOT extend Mage_Rule_Model_Abstract — flat fields replace conditions tree',
        );
    }

    public function test_it_saves_a_rule_with_name_and_replacement_sku(): void
    {
        $rule = $this->makeRule([
            'name'            => 'My CartSwap Rule',
            'replacement_sku' => 'SKU-SWAP-42',
        ]);

        $this->assertGreaterThan(0, (int) $rule->getId());

        $loaded = \Mage::getModel('uptactics_cartswap/rule')->load($rule->getId());
        $this->assertSame('My CartSwap Rule', $loaded->getName());
        $this->assertSame('SKU-SWAP-42', $loaded->getReplacementSku());
    }

    public function test_it_persists_website_ids_via_join_table(): void
    {
        $websiteId = (int) \Mage::getSingleton('core/resource')
            ->getConnection('core_read')
            ->fetchOne('SELECT website_id FROM core_website WHERE website_id > 0 LIMIT 1');
        $this->assertGreaterThan(0, $websiteId);

        $rule = $this->makeRule();
        $rule->setWebsiteIds([$websiteId]);
        $rule->save();

        $count = (int) \Mage::getSingleton('core/resource')
            ->getConnection('core_read')
            ->fetchOne(
                'SELECT COUNT(*) FROM ' . self::$websiteTable . ' WHERE rule_id = ? AND website_id = ?',
                [$rule->getId(), $websiteId],
            );

        $this->assertSame(1, $count);
    }

    public function test_it_loads_website_ids_array_after_load(): void
    {
        $websiteId = (int) \Mage::getSingleton('core/resource')
            ->getConnection('core_read')
            ->fetchOne('SELECT website_id FROM core_website WHERE website_id > 0 LIMIT 1');
        $this->assertGreaterThan(0, $websiteId);

        $rule = $this->makeRule();
        self::$write->insert(self::$websiteTable, [
            'rule_id'    => $rule->getId(),
            'website_id' => $websiteId,
        ]);

        $loaded = \Mage::getModel('uptactics_cartswap/rule')->load($rule->getId());
        $ids = $loaded->getWebsiteIds();

        $this->assertIsArray($ids);
        $this->assertContains((string) $websiteId, $ids);
    }

    public function test_it_confirms_RuleModelTest_no_longer_references_deleted_condition_combine_class_anywhere(): void
    {
        $testFileContents = file_get_contents(__FILE__);
        // Strip this method's own body before checking, to avoid self-referential false-positive.
        $needle = 'Uptactics_CartSwap_Model_Rule_Condition_Combine';
        $countOccurrences = substr_count($testFileContents, $needle);
        // Only occurrence allowed is inside the string literal '$needle' assignment above (1 time).
        $this->assertSame(
            1,
            $countOccurrences,
            'RuleModelTest must not reference the deleted Condition_Combine class outside of this assertion',
        );
    }

    public function test_it_confirms_Model_Rule_Condition_directory_no_longer_exists(): void
    {
        $conditionDir = __DIR__ . '/../../../../../app/code/local/Uptactics/CartSwap/Model/Rule/Condition';
        $this->assertDirectoryDoesNotExist(
            $conditionDir,
            'Model/Rule/Condition directory must be deleted — flat fields replace conditions tree',
        );
    }

    public function test_it_round_trips_parent_sku_through_save_and_load(): void
    {
        $rule = $this->makeRule(['parent_sku' => 'PARENT-SKU-001']);
        $loaded = \Mage::getModel('uptactics_cartswap/rule')->load($rule->getId());
        $this->assertSame('PARENT-SKU-001', $loaded->getParentSku());
    }

    public function test_it_round_trips_accessory_sku_through_save_and_load(): void
    {
        $rule = $this->makeRule(['accessory_sku' => 'ACCESSORY-SKU-002']);
        $loaded = \Mage::getModel('uptactics_cartswap/rule')->load($rule->getId());
        $this->assertSame('ACCESSORY-SKU-002', $loaded->getAccessorySku());
    }

    public function test_it_round_trips_shipping_option_label_through_save_and_load(): void
    {
        $rule = $this->makeRule(['shipping_option_label' => 'Free Shipping']);
        $loaded = \Mage::getModel('uptactics_cartswap/rule')->load($rule->getId());
        $this->assertSame('Free Shipping', $loaded->getShippingOptionLabel());
    }

    public function test_it_allows_shipping_option_label_to_be_saved_as_NULL_meaning_shipping_not_checked(): void
    {
        $rule = $this->makeRule(['shipping_option_label' => null]);
        $loaded = \Mage::getModel('uptactics_cartswap/rule')->load($rule->getId());
        $this->assertNull($loaded->getShippingOptionLabel());
    }

    public function test_it_loads_a_rule_collection_via_setValidationFilter_without_raising_on_a_non_Mage_Rule_rule_instance(): void
    {
        $websiteId = (int) \Mage::getSingleton('core/resource')
            ->getConnection('core_read')
            ->fetchOne('SELECT website_id FROM core_website WHERE website_id > 0 LIMIT 1');
        $this->assertGreaterThan(0, $websiteId);

        // Must not throw even though model no longer extends Mage_Rule_Model_Abstract
        $collection = \Mage::getModel('uptactics_cartswap/rule')
            ->getCollection()
            ->setValidationFilter($websiteId);

        $this->assertInstanceOf(
            \Mage_Rule_Model_Resource_Rule_Collection_Abstract::class,
            $collection,
        );
        // Load must complete without exception
        $collection->load();
        $this->assertIsArray($collection->getItems());
    }

    public function test_it_collection_filters_only_active_rules_for_given_website(): void
    {
        $websiteId = (int) \Mage::getSingleton('core/resource')
            ->getConnection('core_read')
            ->fetchOne('SELECT website_id FROM core_website WHERE website_id > 0 LIMIT 1');
        $this->assertGreaterThan(0, $websiteId);

        $activeRule = $this->makeRule(['name' => 'Active with website', 'is_active' => 1]);
        $activeRule->setWebsiteIds([$websiteId]);
        $activeRule->save();

        $inactiveRule = $this->makeRule(['name' => 'Inactive for website', 'is_active' => 0]);
        $inactiveRule->setWebsiteIds([$websiteId]);
        $inactiveRule->save();

        $noWebsiteRule = $this->makeRule(['name' => 'Active no website', 'is_active' => 1]);

        $collection = \Mage::getModel('uptactics_cartswap/rule')
            ->getCollection()
            ->setValidationFilter($websiteId);

        $ids = $collection->getColumnValues('rule_id');

        $this->assertContains((string) $activeRule->getId(), $ids, 'Active rule with website must be in collection');
        $this->assertNotContains((string) $inactiveRule->getId(), $ids, 'Inactive rule must NOT be in collection');
        $this->assertNotContains((string) $noWebsiteRule->getId(), $ids, 'Rule without website must NOT be in collection');
    }
}
