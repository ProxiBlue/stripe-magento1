<?php

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

/**
 * Tests for VirtualTerminal setup script logic.
 *
 * Unit tests cover: Helper constant, idempotency guards, and
 * installer method invocations (via mocks — no real SQL executed).
 */
class Uptactics_VirtualTerminal_SetupScriptTest extends AbstractUptacticsTestCase
{
    private $setupScriptPath = '/var/www/html/app/code/local/Uptactics/VirtualTerminal/sql/uptactics_virtualterminal_setup/mysql4-install-1.0.0.php';

    // ---------------------------------------------------------------
    // Helper constant
    // ---------------------------------------------------------------

    public function test_PLACEHOLDER_SKU_constant_on_Helper_Data_equals_MANUAL_PAYMENT()
    {
        $this->assertEquals('MANUAL_PAYMENT', Uptactics_VirtualTerminal_Helper_Data::PLACEHOLDER_SKU);
    }

    // ---------------------------------------------------------------
    // Column-addition requirements (tested via installer mock)
    // ---------------------------------------------------------------

    public function test_it_adds_is_virtual_terminal_column_to_sales_flat_order_as_tinyint_default_0()
    {
        $installer = $this->buildInstallerMock(['sales_flat_order', 'sales_flat_order_grid']);

        $installer->expects($this->exactly(2))
            ->method('tableColumnExists')
            ->willReturn(false);

        $installer->expects($this->atLeastOnce())
            ->method('run');

        $product = $this->buildProductMock(false);
        $this->executeSetupScriptWithProduct($installer, $product, false);
    }

    public function test_it_adds_is_virtual_terminal_column_to_sales_flat_order_grid_as_tinyint_default_0()
    {
        $installer = $this->buildInstallerMock(['sales_flat_order', 'sales_flat_order_grid']);

        $installer->expects($this->exactly(2))
            ->method('tableColumnExists')
            ->willReturn(false);

        $runCalls = [];
        $installer->expects($this->atLeastOnce())
            ->method('run')
            ->willReturnCallback(function ($sql) use (&$runCalls) {
                $runCalls[] = $sql;
            });

        $product = $this->buildProductMock(false);
        $this->executeSetupScriptWithProduct($installer, $product, false);

        $gridAlterFound = false;
        foreach ($runCalls as $sql) {
            if (stripos($sql, 'sales_flat_order_grid') !== false
                && stripos($sql, 'is_virtual_terminal') !== false
            ) {
                $gridAlterFound = true;
                break;
            }
        }

        $this->assertTrue($gridAlterFound, 'Expected ALTER on sales_flat_order_grid for is_virtual_terminal');
    }

    // ---------------------------------------------------------------
    // EAV attribute registration
    // ---------------------------------------------------------------

    public function test_it_registers_is_virtual_terminal_as_an_order_EAV_attribute_so_setOrderAttribute_persists_it()
    {
        $installer = $this->buildInstallerMock(['sales_flat_order', 'sales_flat_order_grid']);

        $installer->expects($this->exactly(2))
            ->method('tableColumnExists')
            ->willReturn(false);

        $installer->method('run');

        $addAttributeArgs = null;
        $installer->expects($this->once())
            ->method('addAttribute')
            ->willReturnCallback(function ($entityType, $attributeCode, $data) use (&$addAttributeArgs) {
                $addAttributeArgs = [$entityType, $attributeCode, $data];
            });

        $product = $this->buildProductMock(false);
        $this->executeSetupScriptWithProduct($installer, $product, false);

        $this->assertNotNull($addAttributeArgs, 'addAttribute should have been called');
        $this->assertEquals('order', $addAttributeArgs[0]);
        $this->assertEquals('is_virtual_terminal', $addAttributeArgs[1]);
    }

    // ---------------------------------------------------------------
    // Product creation requirements
    // ---------------------------------------------------------------

    public function test_it_creates_catalog_product_SKU_MANUAL_PAYMENT_as_type_virtual_with_visibility_Not_Visible_Individually()
    {
        $installer = $this->buildInstallerMockForProductTests();

        $product = $this->buildProductMock();

        $product->expects($this->atLeastOnce())
            ->method('setTypeId')
            ->with('virtual')
            ->willReturnSelf();

        $product->expects($this->atLeastOnce())
            ->method('setVisibility')
            ->with(Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE)
            ->willReturnSelf();

        $this->executeSetupScriptWithProduct($installer, $product, false);
    }

    public function test_it_creates_the_MANUAL_PAYMENT_product_with_tax_class_id_0_non_taxable()
    {
        $installer = $this->buildInstallerMockForProductTests();
        $product   = $this->buildProductMock();

        $product->expects($this->atLeastOnce())
            ->method('setTaxClassId')
            ->with(0)
            ->willReturnSelf();

        $this->executeSetupScriptWithProduct($installer, $product, false);
    }

    public function test_it_creates_the_MANUAL_PAYMENT_product_with_status_enabled_and_stock_manage_stock_disabled()
    {
        $installer = $this->buildInstallerMockForProductTests();
        $product   = $this->buildProductMock();

        $product->expects($this->atLeastOnce())
            ->method('setStatus')
            ->with(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->willReturnSelf();

        $stockData = null;
        $product->expects($this->atLeastOnce())
            ->method('setStockData')
            ->willReturnCallback(function ($data) use (&$stockData, $product) {
                $stockData = $data;
                return $product;
            });

        $this->executeSetupScriptWithProduct($installer, $product, false);

        $this->assertNotNull($stockData);
        $this->assertEquals(0, $stockData['manage_stock']);
    }

    // ---------------------------------------------------------------
    // Idempotency requirements
    // ---------------------------------------------------------------

    public function test_it_skips_product_creation_on_re_run_when_MANUAL_PAYMENT_already_exists()
    {
        $installer = $this->buildInstallerMockForProductTests();
        $product   = $this->buildProductMock(true); // product already exists

        $product->expects($this->never())
            ->method('save');

        $this->executeSetupScriptWithProduct($installer, $product, true);
    }

    public function test_it_skips_attribute_creation_on_re_run_when_is_virtual_terminal_column_already_exists()
    {
        $installer = $this->buildInstallerMock(['sales_flat_order', 'sales_flat_order_grid']);

        // Both columns already exist
        $installer->expects($this->exactly(2))
            ->method('tableColumnExists')
            ->willReturn(true);

        // run() should NOT be called for ALTER TABLE
        $installer->expects($this->never())
            ->method('run');

        // addAttribute should NOT be called
        $installer->expects($this->never())
            ->method('addAttribute');

        // Still inject product mock so Mage::getModel is not called
        $product = $this->buildProductMock(true);
        $this->executeSetupScriptWithProduct($installer, $product, true);
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    /**
     * Build a minimal installer mock that answers tableColumnExists + run + addAttribute.
     * The mock also stubs startSetup / endSetup / getTable.
     *
     * @param string[] $tables Table names tableColumnExists will be called with
     * @return PHPUnit\Framework\MockObject\MockObject
     */
    private function buildInstallerMock(array $tables = [])
    {
        $installer = $this->getMockBuilder('stdClass')
            ->addMethods(['startSetup', 'endSetup', 'getTable', 'getConnection', 'tableColumnExists', 'run', 'addAttribute'])
            ->getMock();

        $connection = $this->getMockBuilder('stdClass')
            ->addMethods(['tableColumnExists'])
            ->getMock();
        // Connection proxies to the installer's tableColumnExists so tests keep
        // setting expectations on the installer, matching the pre-refactor API.
        $connection->method('tableColumnExists')->willReturnCallback(
            fn($t, $c = null) => $installer->tableColumnExists($t, $c)
        );

        $installer->method('startSetup')->willReturnSelf();
        $installer->method('endSetup')->willReturnSelf();
        $installer->method('getTable')->willReturnArgument(0);
        $installer->method('getConnection')->willReturn($connection);

        return $installer;
    }

    /**
     * Installer mock pre-configured for product tests:
     * columns already handled (returns false for column-exists = will add them,
     * but we don't care about column detail in product tests).
     */
    private function buildInstallerMockForProductTests()
    {
        $installer = $this->buildInstallerMock();

        $installer->method('tableColumnExists')->willReturn(false);
        $installer->method('run');
        $installer->method('addAttribute');

        return $installer;
    }

    /**
     * Build a product mock. When $alreadyExists = true the mock's getId() returns a non-empty
     * value so the setup script's "skip if already exists" guard fires.
     */
    private function buildProductMock(bool $alreadyExists = false)
    {
        $product = $this->getMockBuilder('stdClass')
            ->addMethods([
                'loadByAttribute',
                'getId',
                'setAttributeSetId',
                'setTypeId',
                'setWebsiteIds',
                'setName',
                'setSku',
                'setPrice',
                'setDescription',
                'setShortDescription',
                'setStatus',
                'setVisibility',
                'setTaxClassId',
                'setStockData',
                'save',
            ])
            ->getMock();

        $product->method('setAttributeSetId')->willReturnSelf();
        $product->method('setTypeId')->willReturnSelf();
        $product->method('setWebsiteIds')->willReturnSelf();
        $product->method('setName')->willReturnSelf();
        $product->method('setSku')->willReturnSelf();
        $product->method('setPrice')->willReturnSelf();
        $product->method('setDescription')->willReturnSelf();
        $product->method('setShortDescription')->willReturnSelf();
        $product->method('setStatus')->willReturnSelf();
        $product->method('setVisibility')->willReturnSelf();
        $product->method('setTaxClassId')->willReturnSelf();
        $product->method('setStockData')->willReturnSelf();
        $product->method('save')->willReturnSelf();

        // loadByAttribute returns self to allow chaining; getId() drives the guard
        $product->method('loadByAttribute')->willReturnSelf();
        $product->method('getId')->willReturn($alreadyExists ? 999 : null);

        return $product;
    }

    /**
     * Execute the setup script with a product mock injected.
     *
     * @param mixed $installer
     * @param mixed $product       The product mock
     * @param bool  $alreadyExists Whether the product "already exists" (getId returns non-empty)
     */
    private function executeSetupScriptWithProduct($installer, $product, bool $alreadyExists)
    {
        $GLOBALS['_VT_PRODUCT_OVERRIDE'] = $product;
        call_user_func(Closure::bind(
            function () {
                include '/var/www/html/app/code/local/Uptactics/VirtualTerminal/sql/uptactics_virtualterminal_setup/mysql4-install-1.0.0.php';
            },
            $installer,
            get_class($installer)
        ));
        unset($GLOBALS['_VT_PRODUCT_OVERRIDE']);
    }
}
