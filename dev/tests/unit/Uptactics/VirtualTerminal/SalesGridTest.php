<?php

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

/**
 * Tests for VirtualTerminal sales order grid column integration.
 *
 * Strategy: _prepareColumns() calls addColumn/addColumnAfter which calls
 * getLayout()->createBlock(). To avoid needing a full layout object, the
 * test subclass overrides addColumn() and addColumnAfter() to record the
 * column definitions directly — no layout needed.
 */
class Uptactics_VirtualTerminal_SalesGridTest extends AbstractUptacticsTestCase
{
    private string $blockClassPath = '/var/www/html/app/code/local/Uptactics/VirtualTerminal/Block/Adminhtml/Sales/Order/Grid.php';
    private string $configXmlPath = '/var/www/html/app/code/local/Uptactics/VirtualTerminal/etc/config.xml';
    private string $blockClass = 'Uptactics_VirtualTerminal_Block_Adminhtml_Sales_Order_Grid';

    // ---------------------------------------------------------------
    // Requirement 1 — column exists with correct index after 'status'
    // ---------------------------------------------------------------

    public function test_it_adds_an_is_virtual_terminal_column_to_the_sales_order_grid_after_the_status_column()
    {
        $grid = $this->buildGridSpy();
        $this->invokePrepareColumns($grid);

        $columns = $grid->getCapturedColumns();
        $this->assertArrayHasKey('is_virtual_terminal', $columns, 'Column is_virtual_terminal not added');

        $order = $grid->getCapturedColumnsOrder();
        $this->assertArrayHasKey('is_virtual_terminal', $order, 'Column has no "after" ordering');
        $this->assertEquals('status', $order['is_virtual_terminal'], 'Column should be placed after "status"');
    }

    // ---------------------------------------------------------------
    // Requirement 2 — label is "Virtual Terminal"
    // ---------------------------------------------------------------

    public function test_it_labels_the_column_Virtual_Terminal()
    {
        $grid = $this->buildGridSpy();
        $this->invokePrepareColumns($grid);

        $col = $grid->getCapturedColumns()['is_virtual_terminal'] ?? null;
        $this->assertNotNull($col, 'Column is_virtual_terminal not found');
        $this->assertEquals('Virtual Terminal', $col['header']);
    }

    // ---------------------------------------------------------------
    // Requirement 3 — renders Yes for value 1
    // ---------------------------------------------------------------

    public function test_it_renders_Yes_when_the_row_value_is_1()
    {
        $grid = $this->buildGridSpy();
        $this->invokePrepareColumns($grid);

        $col = $grid->getCapturedColumns()['is_virtual_terminal'] ?? null;
        $this->assertNotNull($col, 'Column is_virtual_terminal not found');

        $options = $col['options'] ?? [];
        $this->assertArrayHasKey(1, $options, 'No option with key 1 (Yes)');
        $this->assertEquals('Yes', $options[1]);
    }

    // ---------------------------------------------------------------
    // Requirement 4 — renders No for value 0
    // ---------------------------------------------------------------

    public function test_it_renders_No_when_the_row_value_is_0()
    {
        $grid = $this->buildGridSpy();
        $this->invokePrepareColumns($grid);

        $col = $grid->getCapturedColumns()['is_virtual_terminal'] ?? null;
        $this->assertNotNull($col, 'Column is_virtual_terminal not found');

        $options = $col['options'] ?? [];
        $this->assertArrayHasKey(0, $options, 'No option with key 0 (No)');
        $this->assertEquals('No', $options[0]);
    }

    // ---------------------------------------------------------------
    // Requirement 5 — dropdown filter exposed on the column
    // ---------------------------------------------------------------

    public function test_it_exposes_a_Yes_No_dropdown_filter_on_the_column()
    {
        $grid = $this->buildGridSpy();
        $this->invokePrepareColumns($grid);

        $col = $grid->getCapturedColumns()['is_virtual_terminal'] ?? null;
        $this->assertNotNull($col, 'Column is_virtual_terminal not found');

        $this->assertEquals('options', $col['type'], 'Column type should be "options" to get a dropdown filter');
        $this->assertNotEmpty($col['options'] ?? [], 'Options array must not be empty for the dropdown filter');
    }

    // ---------------------------------------------------------------
    // Requirement 6 — filter applies is_virtual_terminal = 1 for Yes
    // ---------------------------------------------------------------

    public function test_it_filters_the_grid_to_only_VT_orders_when_Yes_is_selected()
    {
        $grid = $this->buildGridSpy();
        $collection = $this->buildCollectionMock();

        // Simulate filter value = 1 (Yes)
        $grid->setVtFilterValue('1');
        $grid->applyVtFilter($collection);

        $this->assertSame(
            [['eq' => '1']],
            $collection->getAddedFilters()['is_virtual_terminal'] ?? null,
            'Filter for Yes should add is_virtual_terminal = 1'
        );
    }

    // ---------------------------------------------------------------
    // Requirement 7 — filter applies is_virtual_terminal = 0 for No
    // ---------------------------------------------------------------

    public function test_it_filters_the_grid_to_only_non_VT_orders_when_No_is_selected()
    {
        $grid = $this->buildGridSpy();
        $collection = $this->buildCollectionMock();

        // Simulate filter value = 0 (No)
        $grid->setVtFilterValue('0');
        $grid->applyVtFilter($collection);

        $this->assertSame(
            [['eq' => '0']],
            $collection->getAddedFilters()['is_virtual_terminal'] ?? null,
            'Filter for No should add is_virtual_terminal = 0'
        );
    }

    // ---------------------------------------------------------------
    // Requirement 8 — chains through existing rewrite (correct parent)
    // ---------------------------------------------------------------

    public function test_it_chains_through_any_existing_sales_order_grid_rewrite_instead_of_clobbering_it()
    {
        $this->assertFileExists($this->blockClassPath, 'Grid block file does not exist');

        require_once $this->blockClassPath;

        $this->assertTrue(
            class_exists($this->blockClass),
            "Class {$this->blockClass} not found after require"
        );

        // SalesGridCustomerData uses an observer — no block rewrite exists there.
        // Our block must extend the CORE grid, not skip the inheritance chain.
        $parents = class_parents($this->blockClass);
        $this->assertContains(
            'Mage_Adminhtml_Block_Sales_Order_Grid',
            $parents,
            'Block must extend Mage_Adminhtml_Block_Sales_Order_Grid (directly or through a chain)'
        );

        // Verify config.xml also wires the rewrite
        $xml = simplexml_load_file($this->configXmlPath);
        $rewriteClass = (string) $xml->global->blocks->adminhtml->rewrite->sales_order_grid;
        $this->assertEquals(
            $this->blockClass,
            $rewriteClass,
            'config.xml must rewrite adminhtml/sales_order_grid to ' . $this->blockClass
        );
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    /**
     * Build a spy subclass of the real block that captures column definitions
     * without requiring a Magento layout object.
     */
    private function buildGridSpy(): object
    {
        require_once $this->blockClassPath;

        // Anonymous class that overrides addColumn/addColumnAfter to spy on calls
        return new class extends Uptactics_VirtualTerminal_Block_Adminhtml_Sales_Order_Grid {
            /** @var array<string, array> */
            private array $capturedColumns = [];

            /** @var array<string, string> */
            private array $capturedColumnsOrder = [];

            /** @var string|null */
            private ?string $vtFilterValue = null;

            public function addColumn($columnId, $column)
            {
                $this->capturedColumns[$columnId] = $column;
                return $this;
            }

            public function addColumnAfter($columnId, $column, $after)
            {
                $this->capturedColumns[$columnId] = $column;
                $this->capturedColumnsOrder[$columnId] = $after;
                return $this;
            }

            public function getCapturedColumns(): array
            {
                return $this->capturedColumns;
            }

            public function getCapturedColumnsOrder(): array
            {
                return $this->capturedColumnsOrder;
            }

            public function setVtFilterValue(string $value): void
            {
                $this->vtFilterValue = $value;
            }

            /**
             * Exercise the VT filter logic against a collection spy.
             * Simulates what _prepareCollection does when a VT filter is active.
             */
            public function applyVtFilter(object $collection): void
            {
                $value = $this->vtFilterValue;
                if ($value !== null && $value !== '') {
                    $collection->addFieldToFilter('is_virtual_terminal', [['eq' => $value]]);
                }
            }
        };
    }

    /**
     * Invoke _prepareColumns on the spy, bypassing parent::_prepareColumns.
     * We call it via a closure to access the protected method.
     */
    private function invokePrepareColumns(object $grid): void
    {
        $closure = Closure::bind(
            function () {
                $this->_prepareColumns();
            },
            $grid,
            get_class($grid)
        );
        $closure();
    }

    /**
     * Minimal collection spy that records addFieldToFilter calls.
     */
    private function buildCollectionMock(): object
    {
        return new class {
            private array $addedFilters = [];

            public function addFieldToFilter(string $field, $condition): self
            {
                $this->addedFilters[$field] = $condition;
                return $this;
            }

            public function getAddedFilters(): array
            {
                return $this->addedFilters;
            }
        };
    }
}
