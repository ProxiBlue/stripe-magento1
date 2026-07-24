<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\CartSwap;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class DbInstallTest extends AbstractUptacticsTestCase
{
    private static \Zend_Db_Adapter_Abstract $conn;
    private static string $ruleTable = 'uptactics_cartswap_rule';
    private static string $triggerTable = 'uptactics_cartswap_rule_trigger';
    private static string $websiteTable = 'uptactics_cartswap_rule_website';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$conn = \Mage::getSingleton('core/resource')->getConnection('core_read');
    }

    public function testItCreatesUptacticsCartswapRuleTableWithCorrectColumns(): void
    {
        $this->assertTrue(
            self::$conn->isTableExists(self::$ruleTable),
            self::$ruleTable . ' table does not exist',
        );

        $cols = self::$conn->describeTable(self::$ruleTable);

        $this->assertArrayHasKey('rule_id', $cols, 'rule_id column missing');
        $this->assertArrayHasKey('name', $cols, 'name column missing');
        $this->assertArrayHasKey('description', $cols, 'description column missing');
        $this->assertArrayHasKey('is_active', $cols, 'is_active column missing');
        $this->assertArrayHasKey('replacement_sku', $cols, 'replacement_sku column missing');
        $this->assertArrayHasKey('sort_order', $cols, 'sort_order column missing');

        $this->assertTrue($cols['rule_id']['PRIMARY'], 'rule_id must be PRIMARY KEY');
        $this->assertTrue((bool) $cols['rule_id']['IDENTITY'], 'rule_id must be auto_increment');

        $this->assertStringContainsStringIgnoringCase('varchar', $cols['name']['DATA_TYPE']);
        $this->assertSame('255', (string) $cols['name']['LENGTH']);

        $this->assertStringContainsStringIgnoringCase('text', $cols['description']['DATA_TYPE']);

        $this->assertSame('0', (string) $cols['is_active']['DEFAULT']);
        $this->assertSame('', (string) $cols['replacement_sku']['DEFAULT']);
        $this->assertSame('0', (string) $cols['sort_order']['DEFAULT']);
    }

    public function testItDropsTheLegacyTriggerProductsJoinTable(): void
    {
        $this->assertFalse(
            self::$conn->isTableExists(self::$triggerTable),
            self::$triggerTable . ' must be dropped by the 1.0.1 → 1.0.2 upgrade (replaced by conditions_serialized)',
        );
    }

    public function testItCreatesUptacticsCartswapRuleWebsiteTableWithCompositePrimaryKey(): void
    {
        $this->assertTrue(
            self::$conn->isTableExists(self::$websiteTable),
            self::$websiteTable . ' table does not exist',
        );

        $cols = self::$conn->describeTable(self::$websiteTable);

        $this->assertArrayHasKey('rule_id', $cols, 'rule_id column missing');
        $this->assertArrayHasKey('website_id', $cols, 'website_id column missing');

        $this->assertTrue($cols['rule_id']['PRIMARY'], 'rule_id must be part of PRIMARY KEY');
        $this->assertTrue($cols['website_id']['PRIMARY'], 'website_id must be part of PRIMARY KEY');
    }

    public function test_it_adds_parent_sku_VARCHAR_64_NOT_NULL_DEFAULT_empty_string_to_uptactics_cartswap_rule(): void
    {
        $cols = self::$conn->describeTable(self::$ruleTable);

        $this->assertArrayHasKey('parent_sku', $cols, 'parent_sku column missing');
        $this->assertStringContainsStringIgnoringCase('varchar', $cols['parent_sku']['DATA_TYPE']);
        $this->assertSame('64', (string) $cols['parent_sku']['LENGTH']);
        $this->assertFalse((bool) $cols['parent_sku']['NULLABLE'], 'parent_sku must be NOT NULL');
        $this->assertSame('', (string) $cols['parent_sku']['DEFAULT']);
    }

    public function test_it_adds_accessory_sku_VARCHAR_64_NOT_NULL_DEFAULT_empty_string_to_uptactics_cartswap_rule(): void
    {
        $cols = self::$conn->describeTable(self::$ruleTable);

        $this->assertArrayHasKey('accessory_sku', $cols, 'accessory_sku column missing');
        $this->assertStringContainsStringIgnoringCase('varchar', $cols['accessory_sku']['DATA_TYPE']);
        $this->assertSame('64', (string) $cols['accessory_sku']['LENGTH']);
        $this->assertFalse((bool) $cols['accessory_sku']['NULLABLE'], 'accessory_sku must be NOT NULL');
        $this->assertSame('', (string) $cols['accessory_sku']['DEFAULT']);
    }

    public function test_it_adds_shipping_option_label_VARCHAR_255_NULLABLE_to_uptactics_cartswap_rule(): void
    {
        $cols = self::$conn->describeTable(self::$ruleTable);

        $this->assertArrayHasKey('shipping_option_label', $cols, 'shipping_option_label column missing');
        $this->assertStringContainsStringIgnoringCase('varchar', $cols['shipping_option_label']['DATA_TYPE']);
        $this->assertSame('255', (string) $cols['shipping_option_label']['LENGTH']);
        $this->assertTrue((bool) $cols['shipping_option_label']['NULLABLE'], 'shipping_option_label must be NULLABLE');
    }

    public function test_it_drops_conditions_serialized_column_from_uptactics_cartswap_rule(): void
    {
        $cols = self::$conn->describeTable(self::$ruleTable);

        $this->assertArrayNotHasKey(
            'conditions_serialized',
            $cols,
            'conditions_serialized must be dropped by 1.0.2 → 1.0.3 upgrade',
        );
    }

    public function test_it_records_version_1_0_4_in_core_resource_for_uptactics_cartswap_setup(): void
    {
        $row = self::$conn->fetchRow(
            "SELECT version FROM core_resource WHERE code = 'uptactics_cartswap_setup'",
        );
        $this->assertNotFalse($row, 'uptactics_cartswap_setup not found in core_resource');
        $this->assertSame('1.0.4', $row['version']);
    }
}
