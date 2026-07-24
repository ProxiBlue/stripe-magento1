<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\CartSwap;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class AdminEditFormTest extends AbstractUptacticsTestCase
{
    private static string $base = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$base = static::$rootDir . 'app/code/local/Uptactics/CartSwap/Block/Adminhtml/Rule/';

        $files = [
            self::$base . 'Edit.php',
            self::$base . 'Edit/Form.php',
            self::$base . 'Edit/Tabs.php',
            self::$base . 'Edit/Tab/Main.php',
        ];

        foreach ($files as $file) {
            if (file_exists($file)) {
                require_once $file;
            }
        }

        // Register a rule in registry for tab tests
        if (!\Mage::registry('current_cartswap_rule')) {
            \Mage::register('current_cartswap_rule', new \Uptactics_CartSwap_Model_Rule());
        }
    }

    public function test_it_edit_block_class_exists_and_is_instantiable(): void
    {
        $this->assertTrue(
            class_exists('Uptactics_CartSwap_Block_Adminhtml_Rule_Edit'),
            'Edit block class does not exist'
        );

        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit();
        $this->assertInstanceOf(
            \Mage_Adminhtml_Block_Widget_Form_Container::class,
            $block
        );
    }

    public function test_it_main_tab_has_name_replacement_sku_is_active_website_ids_and_sort_order_fields(): void
    {
        $this->assertTrue(
            class_exists('Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main'),
            'Main tab class does not exist'
        );

        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $this->assertNotNull($form, 'Form not set after _prepareForm');

        $this->assertNotNull($form->getElement('rule_name'), 'name field missing');
        $this->assertNotNull($form->getElement('rule_replacement_sku'), 'replacement_sku field missing');
        $this->assertNotNull($form->getElement('rule_is_active'), 'is_active field missing');
        $this->assertNotNull($form->getElement('rule_website_ids'), 'website_ids field missing');
        $this->assertNotNull($form->getElement('rule_sort_order'), 'sort_order field missing');
    }

    public function test_it_replacement_sku_field_is_marked_required(): void
    {
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $field = $form->getElement('rule_replacement_sku');
        $this->assertNotNull($field, 'replacement_sku field missing');
        $this->assertTrue((bool) $field->getRequired(), 'replacement_sku must be required');
    }

    public function test_it_tabs_block_registers_only_the_main_tab(): void
    {
        $this->assertTrue(
            class_exists('Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tabs'),
            'Tabs block class does not exist'
        );

        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tabs();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_beforeToHtml');
        $method->setAccessible(true);
        $method->invoke($block);

        $tabIds = $block->getTabsIds();

        $this->assertContains('main_section', $tabIds, 'main_section tab not registered');
        $this->assertNotContains('trigger_section', $tabIds, 'trigger_section tab must NOT be registered');
    }

    public function test_it_caches_the_shipping_option_label_options_to_avoid_repeat_DB_queries(): void
    {
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_getShippingOptionLabelOptions');
        $method->setAccessible(true);

        $first = $method->invoke($block);
        $second = $method->invoke($block);

        $this->assertSame($first, $second, 'Options must be the same array instance on second call (cached)');

        $prop = $ref->getProperty('_shippingOptionLabelOptions');
        $prop->setAccessible(true);
        $this->assertNotNull($prop->getValue($block), 'Cache property must be set after first call');
    }

    public function test_it_pre_populates_shipping_option_label_from_the_rule_in_registry_when_editing(): void
    {
        $rule = new \Uptactics_CartSwap_Model_Rule();
        $rule->setData([
            'rule_id'               => 99,
            'shipping_option_label' => 'Standard',
        ]);

        if (\Mage::registry('current_cartswap_rule')) {
            \Mage::unregister('current_cartswap_rule');
        }
        \Mage::register('current_cartswap_rule', $rule);

        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $this->assertSame('Standard', $form->getElement('rule_shipping_option_label')->getValue(), 'shipping_option_label must pre-populate');

        // restore blank rule for other tests
        \Mage::unregister('current_cartswap_rule');
        \Mage::register('current_cartswap_rule', new \Uptactics_CartSwap_Model_Rule());
    }

    public function test_it_pre_populates_parent_sku_and_accessory_sku_from_the_rule_in_registry_when_editing(): void
    {
        $rule = new \Uptactics_CartSwap_Model_Rule();
        $rule->setData([
            'rule_id'      => 99,
            'parent_sku'   => 'PARENT-001',
            'accessory_sku' => 'ACC-002',
        ]);

        if (\Mage::registry('current_cartswap_rule')) {
            \Mage::unregister('current_cartswap_rule');
        }
        \Mage::register('current_cartswap_rule', $rule);

        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $this->assertSame('PARENT-001', $form->getElement('rule_parent_sku')->getValue(), 'parent_sku must pre-populate');
        $this->assertSame('ACC-002', $form->getElement('rule_accessory_sku')->getValue(), 'accessory_sku must pre-populate');

        // restore blank rule for other tests
        \Mage::unregister('current_cartswap_rule');
        \Mage::register('current_cartswap_rule', new \Uptactics_CartSwap_Model_Rule());
    }

    public function test_it_populates_shipping_option_label_select_with_a_blank_Any_option_as_the_first_choice(): void
    {
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $field = $form->getElement('rule_shipping_option_label');
        $this->assertNotNull($field, 'shipping_option_label field missing');

        $values = $field->getValues();
        $this->assertIsArray($values, 'values must be an array');
        $keys = array_keys($values);
        $this->assertSame('', $keys[0], 'first option key must be empty string');
        $this->assertStringContainsString('Any', $values[''], 'first option label must contain "Any"');
    }

    public function test_it_does_NOT_mark_shipping_option_label_as_required(): void
    {
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $field = $form->getElement('rule_shipping_option_label');
        $this->assertNotNull($field, 'shipping_option_label field missing');
        $this->assertFalse((bool) $field->getRequired(), 'shipping_option_label must NOT be required');
    }

    public function test_it_adds_shipping_option_label_field_to_the_Main_tab_with_html_name_rule_shipping_option_label(): void
    {
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $field = $form->getElement('rule_shipping_option_label');
        $this->assertNotNull($field, 'shipping_option_label field missing');
        $this->assertSame('rule[shipping_option_label]', $field->getName(), 'shipping_option_label HTML name must be rule[shipping_option_label]');
    }

    public function test_it_marks_accessory_sku_field_as_required(): void
    {
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $field = $form->getElement('rule_accessory_sku');
        $this->assertNotNull($field, 'accessory_sku field missing');
        $this->assertTrue((bool) $field->getRequired(), 'accessory_sku must be required');
    }

    public function test_it_adds_accessory_sku_field_to_the_Main_tab_with_html_name_rule_accessory_sku(): void
    {
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $field = $form->getElement('rule_accessory_sku');
        $this->assertNotNull($field, 'accessory_sku field missing');
        $this->assertSame('rule[accessory_sku]', $field->getName(), 'accessory_sku HTML name must be rule[accessory_sku]');
    }

    public function test_it_marks_parent_sku_field_as_required(): void
    {
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $field = $form->getElement('rule_parent_sku');
        $this->assertNotNull($field, 'parent_sku field missing');
        $this->assertTrue((bool) $field->getRequired(), 'parent_sku must be required');
    }

    public function test_it_adds_parent_sku_field_to_the_Main_tab_with_html_name_rule_parent_sku(): void
    {
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();
        $field = $form->getElement('rule_parent_sku');
        $this->assertNotNull($field, 'parent_sku field missing');
        $this->assertSame('rule[parent_sku]', $field->getName(), 'parent_sku HTML name must be rule[parent_sku]');
    }

    public function test_it_main_tab_field_names_are_namespaced_under_rule(): void
    {
        $block = new \Uptactics_CartSwap_Block_Adminhtml_Rule_Edit_Tab_Main();

        $ref = new \ReflectionClass($block);
        $method = $ref->getMethod('_prepareForm');
        $method->setAccessible(true);
        $method->invoke($block);

        $form = $block->getForm();

        $checks = [
            'rule_name'           => 'rule[name]',
            'rule_replacement_sku' => 'rule[replacement_sku]',
            'rule_is_active'      => 'rule[is_active]',
            'rule_sort_order'     => 'rule[sort_order]',
        ];

        foreach ($checks as $elementId => $expectedName) {
            $element = $form->getElement($elementId);
            $this->assertNotNull($element, "{$elementId} field missing");
            $this->assertSame($expectedName, $element->getName(), "{$elementId} HTML name must be {$expectedName}");
        }

        $websiteField = $form->getElement('rule_website_ids');
        $this->assertNotNull($websiteField, 'rule_website_ids field missing');
        // multiselect name should include []
        $this->assertStringContainsString('rule[website_ids]', $websiteField->getName());
    }
}
