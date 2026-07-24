<?php
declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\Autorelated\Setup;

use OpenMage\Tests\Unit\Uptactics\Support\AbstractUptacticsTestCase;

class ModuleSetupTest extends AbstractUptacticsTestCase
{
    private const CONFIG = 'app/code/local/Uptactics/Autorelated/etc/config.xml';
    private const SETUP_DIR = 'app/code/local/Uptactics/Autorelated/sql/uptactics_autorelated_setup';
    private const DATA_DIR = 'app/code/local/Uptactics/Autorelated/data/uptactics_autorelated_setup';
    private const HELPER = 'app/code/local/Uptactics/Autorelated/Helper/Data.php';

    private function loadConfig(): \SimpleXMLElement
    {
        $xml = simplexml_load_string($this->readFile(self::CONFIG));
        $this->assertNotFalse($xml, 'config.xml must be valid XML');
        return $xml;
    }

    public function test_it_declares_module_version_1_2_0(): void
    {
        $xml = $this->loadConfig();
        $version = (string) $xml->modules->Uptactics_Autorelated->version;
        $this->assertSame('1.2.0', $version, "Module version must be exactly 1.2.0, got {$version}");
    }

    public function test_it_registers_the_uptactics_autorelated_setup_resource_using_core_setup(): void
    {
        $xml = $this->loadConfig();
        $resource = $xml->global->resources->uptactics_autorelated_setup ?? null;
        $this->assertNotNull($resource, 'Must declare <uptactics_autorelated_setup> under <global><resources>');
        $use = (string) ($resource->connection->use ?? '');
        $this->assertSame('core_setup', $use, 'connection/use must be core_setup');
    }

    public function test_it_uses_the_catalog_eav_setup_class_so_removeAttribute_is_available(): void
    {
        $xml = $this->loadConfig();
        $resource = $xml->global->resources->uptactics_autorelated_setup ?? null;
        $this->assertNotNull($resource, 'precondition: setup resource must exist');
        $class = (string) ($resource->setup->class ?? '');
        $this->assertSame(
            'Mage_Catalog_Model_Resource_Eav_Mysql4_Setup',
            $class,
            'Setup class must be Mage_Catalog_Model_Resource_Eav_Mysql4_Setup'
        );
    }

    public function test_it_preserves_the_AW_Autorelated_module_dependency(): void
    {
        $xml = $this->loadConfig();
        $dep = $xml->modules->Uptactics_Autorelated->depends->AW_Autorelated ?? null;
        $this->assertNotNull($dep, 'Dependency on AW_Autorelated must be preserved');
    }

    public function test_it_adds_the_accessory_role_column_guarded_by_tableColumnExists(): void
    {
        $sql = $this->readFile(self::SETUP_DIR . '/mysql4-install-1.1.0.php');
        $this->assertMatchesRegularExpression(
            '/->tableColumnExists\([^)]*[\'"]accessory_role[\'"]/i',
            $sql,
            'accessory_role column add must be guarded by tableColumnExists'
        );
        $this->assertMatchesRegularExpression(
            '/ADD\s+COLUMN\s+`?accessory_role`?\s+VARCHAR\(\s*32\s*\)/i',
            $sql,
            'accessory_role must be VARCHAR(32)'
        );
    }

    public function test_it_does_not_add_an_inherit_parent_shipping_column_in_the_install_script(): void
    {
        $sql = $this->readFile(self::SETUP_DIR . '/mysql4-install-1.1.0.php');
        $this->assertDoesNotMatchRegularExpression(
            '/inherit_parent_shipping/i',
            $sql,
            'inherit_parent_shipping must NOT appear in the install script'
        );
    }

    public function test_it_ships_no_data_install_script_for_this_resource(): void
    {
        $dataInstall = self::DATA_DIR . '/data-install-1.1.0.php';
        $this->assertFileDoesNotExist(
            $this->path($dataInstall),
            'data-install-1.1.0.php must NOT exist — see version-sequencing rationale in task description'
        );
    }

    public function test_it_targets_the_awautorelated_blocks_table_alias(): void
    {
        $sql = $this->readFile(self::SETUP_DIR . '/mysql4-install-1.1.0.php');
        $this->assertStringContainsString(
            'awautorelated/blocks',
            $sql,
            'Install script must use the awautorelated/blocks table alias'
        );
    }

    public function test_it_leaves_no_dangling_reference_to_removed_cart_symbols_in_Helper_Data_php(): void
    {
        $src = $this->readFile(self::HELPER);
        $forbidden = [
            'inherit_parent_shipping',
            'parent_sku',
            'parent_id',
            'accessory_required_qty',
            'RelatedShipping',
            'enforceAccessory',
        ];
        foreach ($forbidden as $symbol) {
            $this->assertStringNotContainsStringIgnoringCase(
                $symbol,
                $src,
                "Helper/Data.php must not reference removed cart symbol: {$symbol}"
            );
        }
    }
}
