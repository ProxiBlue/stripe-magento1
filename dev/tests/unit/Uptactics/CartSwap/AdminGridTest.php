<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\CartSwap;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class AdminGridTest extends AbstractUptacticsTestCase
{
    public function test_it_grid_container_block_class_exists_and_is_instantiable(): void
    {
        $this->assertTrue(
            class_exists('Uptactics_CartSwap_Block_Adminhtml_Rule'),
            'Container block class must exist'
        );
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule();
        $this->assertInstanceOf('Mage_Adminhtml_Block_Widget_Grid_Container', $block);
    }

    public function test_it_grid_block_class_exists_and_is_instantiable(): void
    {
        $this->assertTrue(
            class_exists('Uptactics_CartSwap_Block_Adminhtml_Rule_Grid'),
            'Grid block class must exist'
        );
        $grid = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Grid();
        $this->assertInstanceOf('Mage_Adminhtml_Block_Widget_Grid', $grid);
    }

    public function test_it_grid_defines_rule_id_name_replacement_sku_is_active_and_sort_order_columns(): void
    {
        $grid = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Grid();
        $grid->setLayout(\Mage::app()->getLayout());
        $method = new \ReflectionMethod($grid, '_prepareColumns');
        $method->setAccessible(true);
        $method->invoke($grid);

        $this->assertNotNull($grid->getColumn('rule_id'), 'rule_id column must exist');
        $this->assertNotNull($grid->getColumn('name'), 'name column must exist');
        $this->assertNotNull($grid->getColumn('replacement_sku'), 'replacement_sku column must exist');
        $this->assertNotNull($grid->getColumn('is_active'), 'is_active column must exist');
        $this->assertNotNull($grid->getColumn('sort_order'), 'sort_order column must exist');
    }

    public function test_it_grid_container_sets_correct_block_group_and_controller(): void
    {
        $container = new \Uptactics_CartSwap_Block_Adminhtml_Rule();

        $blockGroupProp = new \ReflectionProperty($container, '_blockGroup');
        $blockGroupProp->setAccessible(true);
        $this->assertSame('uptactics_cartswap', $blockGroupProp->getValue($container));

        $controllerProp = new \ReflectionProperty($container, '_controller');
        $controllerProp->setAccessible(true);
        $this->assertSame('adminhtml_rule', $controllerProp->getValue($container));
    }

    public function test_it_grid_uses_uptactics_cartswap_resource_collection(): void
    {
        $grid = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Grid();
        $method = new \ReflectionMethod($grid, '_prepareCollection');
        $method->setAccessible(true);
        $method->invoke($grid);

        $collection = $grid->getCollection();
        $this->assertInstanceOf(
            'Uptactics_CartSwap_Model_Resource_Rule_Collection',
            $collection,
            'Grid must use uptactics_cartswap/rule_collection'
        );
    }
}
