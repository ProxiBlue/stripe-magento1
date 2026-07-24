<?php
declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\Autorelated\Setup;

use OpenMage\Tests\Unit\Uptactics\Support\AbstractUptacticsTestCase;

class UpgradeScriptsTest extends AbstractUptacticsTestCase
{
    private const SCHEMA_UPGRADE = 'app/code/local/Uptactics/Autorelated/sql/uptactics_autorelated_setup/mysql4-upgrade-1.1.0-1.2.0.php';
    private const DATA_UPGRADE   = 'app/code/local/Uptactics/Autorelated/data/uptactics_autorelated_setup/data-upgrade-1.1.0-1.2.0.php';
    private const DATA_INSTALL   = 'app/code/local/Uptactics/Autorelated/data/uptactics_autorelated_setup/data-install-1.1.0.php';
    private const SCHEMA_INSTALL = 'app/code/local/Uptactics/Autorelated/sql/uptactics_autorelated_setup/mysql4-install-1.1.0.php';

    public function test_it_provides_a_1_1_0_to_1_2_0_schema_upgrade_script(): void
    {
        $this->assertFileExists(
            $this->path(self::SCHEMA_UPGRADE),
            'mysql4-upgrade-1.1.0-1.2.0.php must exist'
        );
    }

    public function test_it_drops_the_inherit_parent_shipping_column_guarded_by_tableColumnExists(): void
    {
        $sql = $this->readFile(self::SCHEMA_UPGRADE);
        $this->assertMatchesRegularExpression(
            '/->tableColumnExists\([^)]*[\'"]inherit_parent_shipping[\'"]/i',
            $sql,
            'DROP of inherit_parent_shipping must be guarded by tableColumnExists'
        );
        $this->assertMatchesRegularExpression(
            '/DROP\s+COLUMN\s+`?inherit_parent_shipping`?/i',
            $sql,
            'Schema upgrade must DROP COLUMN inherit_parent_shipping'
        );
    }

    public function test_it_provides_a_1_1_0_to_1_2_0_data_upgrade_script(): void
    {
        $this->assertFileExists(
            $this->path(self::DATA_UPGRADE),
            'data-upgrade-1.1.0-1.2.0.php must exist'
        );
    }

    public function test_it_removes_the_accessory_required_qty_product_attribute(): void
    {
        $src = $this->readFile(self::DATA_UPGRADE);
        $this->assertStringContainsString(
            'removeAttribute',
            $src,
            'Data upgrade must call removeAttribute'
        );
        $this->assertStringContainsString(
            'accessory_required_qty',
            $src,
            'Data upgrade must reference accessory_required_qty'
        );
    }

    public function test_it_does_not_ship_a_data_install_script_that_adds_accessory_required_qty(): void
    {
        $this->assertFileDoesNotExist(
            $this->path(self::DATA_INSTALL),
            'data-install-1.1.0.php must NOT exist'
        );
    }

    public function test_it_leaves_accessory_role_intact_after_upgrade(): void
    {
        $schemaSql = $this->readFile(self::SCHEMA_UPGRADE);
        $this->assertDoesNotMatchRegularExpression(
            '/DROP\s+COLUMN\s+`?accessory_role`?/i',
            $schemaSql,
            'Schema upgrade must NOT drop accessory_role'
        );
        $installSql = $this->readFile(self::SCHEMA_INSTALL);
        $this->assertStringContainsString(
            'accessory_role',
            $installSql,
            'accessory_role must still be present in the install script'
        );
    }
}
