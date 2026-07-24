<?php
declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\Autorelated;

use OpenMage\Tests\Unit\Uptactics\Support\AbstractUptacticsTestCase;

/**
 * @group integration
 */
class IntegrationVerificationTest extends AbstractUptacticsTestCase
{
    private const RESOURCE_NAME = 'uptactics_autorelated_setup';
    private const BLOCKS_TABLE_ALIAS = 'awautorelated/blocks';

    private static ?\Mage_Catalog_Model_Resource_Eav_Mysql4_Setup $setup = null;
    private static ?\Varien_Db_Adapter_Pdo_Mysql $conn = null;
    private static ?string $blocksTable = null;

    public static function setUpBeforeClass(): void
    {
        self::bootMage();
        self::$setup = new \Mage_Catalog_Model_Resource_Eav_Mysql4_Setup(self::RESOURCE_NAME);
        self::$conn  = \Mage::getSingleton('core/resource')->getConnection('core_write');
        self::$blocksTable = self::$setup->getTable(self::BLOCKS_TABLE_ALIAS);
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (self::$conn === null) {
            return;
        }
        $this->restoreFullState(self::$blocksTable);
        $this->resetVersionCache();
    }

    protected function tearDown(): void
    {
        if (self::$conn !== null) {
            $this->restoreFullState(self::$blocksTable);
        }
        parent::tearDown();
    }

    public function test_it_passes_the_full_Uptactics_unit_suite(): void
    {
        $phpunit = $this->path('dev/phpunit.phar');
        $config  = $this->path('dev/phpunit.xml.dist');
        $this->assertFileExists($phpunit, 'PHPUnit phar must exist');
        $this->assertFileExists($config, 'phpunit.xml.dist must exist');

        $output   = [];
        $exitCode = 0;
        exec(
            "php {$phpunit} -c {$config} --testsuite Uptactics --exclude-group integration 2>&1",
            $output,
            $exitCode
        );
        $outputStr = implode("\n", $output);

        $this->assertSame(0, $exitCode, "Full Uptactics suite must pass.\nOutput:\n{$outputStr}");
    }

    public function test_it_ends_a_fresh_install_with_accessory_role_and_without_the_removed_artifacts(): void
    {
        $table = self::$blocksTable;

        $this->seedFreshInstallState($table);

        $setup = new \Mage_Catalog_Model_Resource_Eav_Mysql4_Setup(self::RESOURCE_NAME);
        $setup->applyAllUpdates();
        $setup->applyAllDataUpdates();

        self::$conn->resetDdlCache($table);

        $this->assertTrue(
            (bool) self::$conn->tableColumnExists($table, 'accessory_role'),
            'Fresh install must create accessory_role column'
        );
        $this->assertFalse(
            (bool) self::$conn->tableColumnExists($table, 'inherit_parent_shipping'),
            'Fresh install must NOT create inherit_parent_shipping column'
        );
        $this->assertAttributeDoesNotExist('accessory_required_qty');
    }

    public function test_it_ends_an_upgraded_1_1_0_database_without_inherit_parent_shipping(): void
    {
        $table = self::$blocksTable;

        $setup = new \Mage_Catalog_Model_Resource_Eav_Mysql4_Setup(self::RESOURCE_NAME);
        $setup->applyAllUpdates();
        $setup->applyAllDataUpdates();

        self::$conn->resetDdlCache($table);

        $this->assertFalse(
            (bool) self::$conn->tableColumnExists($table, 'inherit_parent_shipping'),
            'After 1.1.0 → 1.2.0 upgrade, inherit_parent_shipping must not exist'
        );
    }

    public function test_it_ends_an_upgraded_1_1_0_database_without_accessory_required_qty(): void
    {
        $setup = new \Mage_Catalog_Model_Resource_Eav_Mysql4_Setup(self::RESOURCE_NAME);
        $setup->applyAllUpdates();
        $setup->applyAllDataUpdates();

        $this->assertAttributeDoesNotExist('accessory_required_qty');
    }

    public function test_it_reports_resource_version_1_2_0_after_updates(): void
    {
        $setup = new \Mage_Catalog_Model_Resource_Eav_Mysql4_Setup(self::RESOURCE_NAME);
        $setup->applyAllUpdates();
        $setup->applyAllDataUpdates();

        $row = self::$conn->fetchRow(
            "SELECT version, data_version FROM core_resource WHERE code = ?",
            [self::RESOURCE_NAME]
        );

        $this->assertSame('1.2.0', $row['version'], 'DB version must be 1.2.0 after upgrade');
        $this->assertSame('1.2.0', $row['data_version'], 'DB data_version must be 1.2.0 after upgrade');
    }

    public function test_it_shows_only_expected_scope_in_gitnexus_detect_changes(): void
    {
        $whichOut  = [];
        $whichCode = 0;
        exec('which gitnexus 2>&1', $whichOut, $whichCode);
        if ($whichCode !== 0) {
            $this->markTestSkipped('gitnexus CLI not available in this environment');
        }

        $output   = [];
        $exitCode = 0;
        exec('gitnexus detect-changes --scope unstaged 2>&1', $output, $exitCode);
        $outputStr = implode("\n", $output);

        $unavailablePatterns = ['stale', 'not found', 'no indexed', 'run: gitnexus analyze'];
        foreach ($unavailablePatterns as $pattern) {
            if (stripos($outputStr, $pattern) !== false) {
                $this->markTestSkipped('gitnexus index unavailable: ' . $outputStr);
            }
        }

        $unexpected = [
            'enforceAccessory',
            'RelatedShipping',
        ];

        foreach ($unexpected as $symbol) {
            $this->assertStringNotContainsStringIgnoringCase(
                $symbol,
                $outputStr,
                "gitnexus detect-changes must not report unexpected symbol: {$symbol}\nOutput:\n{$outputStr}"
            );
        }
    }

    private function alterTable(string $sql): void
    {
        self::$conn->query('SET SESSION innodb_strict_mode=0');
        self::$conn->query($sql);
        self::$conn->query('SET SESSION innodb_strict_mode=1');
        self::$conn->resetDdlCache(self::$blocksTable);
    }

    private function columnExists(string $table, string $column): bool
    {
        self::$conn->resetDdlCache($table);
        return (bool) self::$conn->tableColumnExists($table, $column);
    }

    private function seedFreshInstallState(string $table): void
    {
        if ($this->columnExists($table, 'inherit_parent_shipping')) {
            $this->alterTable(
                "ALTER TABLE `{$table}` DROP COLUMN `inherit_parent_shipping`"
            );
        }

        if ($this->columnExists($table, 'accessory_role')) {
            $this->alterTable(
                "ALTER TABLE `{$table}` DROP COLUMN `accessory_role`"
            );
        }

        $this->removeAccessoryRequiredQtyAttribute();
        $this->removeResourceRow();
    }

    private function restoreFullState(string $table): void
    {
        if (!$this->columnExists($table, 'inherit_parent_shipping')) {
            $this->alterTable(
                "ALTER TABLE `{$table}` ADD COLUMN `inherit_parent_shipping` TINYINT(1) NOT NULL DEFAULT 0"
            );
        }

        if (!$this->columnExists($table, 'accessory_role')) {
            $this->alterTable(
                "ALTER TABLE `{$table}` ADD COLUMN `accessory_role` VARCHAR(32) NOT NULL DEFAULT ''"
            );
        }

        $this->ensureAccessoryRequiredQtyAttribute();
        $this->setResourceVersion('1.1.0');
    }

    private function ensureAccessoryRequiredQtyAttribute(): void
    {
        $row = self::$conn->fetchRow(
            "SELECT attribute_id FROM eav_attribute WHERE attribute_code = 'accessory_required_qty'"
        );
        if (empty($row)) {
            self::$conn->query(
                "INSERT INTO eav_attribute
                    (entity_type_id, attribute_code, backend_type, frontend_input, frontend_label, is_required, is_user_defined, is_unique)
                 SELECT entity_type_id, 'accessory_required_qty', 'int', 'text', 'Accessory Required Qty', 0, 0, 0
                 FROM eav_entity_type WHERE entity_type_code = 'catalog_product'"
            );
            $inserted = self::$conn->fetchRow(
                "SELECT attribute_id FROM eav_attribute WHERE attribute_code = 'accessory_required_qty'"
            );
            if (!empty($inserted)) {
                self::$conn->query(
                    "INSERT IGNORE INTO catalog_eav_attribute (attribute_id) VALUES (?)",
                    [$inserted['attribute_id']]
                );
            }
        }
    }

    private function removeAccessoryRequiredQtyAttribute(): void
    {
        $row = self::$conn->fetchRow(
            "SELECT attribute_id FROM eav_attribute WHERE attribute_code = 'accessory_required_qty'"
        );
        if (!empty($row)) {
            self::$conn->query(
                "DELETE FROM catalog_eav_attribute WHERE attribute_id = ?",
                [$row['attribute_id']]
            );
            self::$conn->query(
                "DELETE FROM eav_attribute WHERE attribute_id = ?",
                [$row['attribute_id']]
            );
        }
    }

    private function setResourceVersion(string $version): void
    {
        $exists = (int) self::$conn->fetchOne(
            "SELECT COUNT(*) FROM core_resource WHERE code = ?",
            [self::RESOURCE_NAME]
        );
        if ($exists > 0) {
            self::$conn->query(
                "UPDATE core_resource SET version = ?, data_version = ? WHERE code = ?",
                [$version, $version, self::RESOURCE_NAME]
            );
        } else {
            self::$conn->query(
                "INSERT INTO core_resource (code, version, data_version) VALUES (?, ?, ?)",
                [self::RESOURCE_NAME, $version, $version]
            );
        }
    }

    private function removeResourceRow(): void
    {
        self::$conn->query(
            "DELETE FROM core_resource WHERE code = ?",
            [self::RESOURCE_NAME]
        );
    }

    private function assertAttributeDoesNotExist(string $code): void
    {
        $row = self::$conn->fetchRow(
            "SELECT attribute_id FROM eav_attribute WHERE attribute_code = ?",
            [$code]
        );
        $this->assertEmpty(
            $row,
            "EAV attribute '{$code}' must not exist after upgrade"
        );
    }

    private function resetVersionCache(): void
    {
        $resRef = new \ReflectionClass(\Mage_Core_Model_Resource_Resource::class);

        $versions = $resRef->getProperty('_versions');
        $versions->setAccessible(true);
        $versions->setValue(null, null);

        $dataVersions = $resRef->getProperty('_dataVersions');
        $dataVersions->setAccessible(true);
        $dataVersions->setValue(null, null);

        $setupRef = new \ReflectionClass(\Mage_Core_Model_Resource_Setup::class);
        $checked = $setupRef->getProperty('_schemaUpdatesChecked');
        $checked->setAccessible(true);
        $checked->setValue(null, false);
    }
}
