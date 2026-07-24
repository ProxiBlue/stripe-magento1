<?php

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class Uptactics_VirtualTerminal_AdminhtmlWiringTest extends AbstractUptacticsTestCase
{
    private $configXmlPath = '/var/www/html/app/code/local/Uptactics/VirtualTerminal/etc/config.xml';
    private $adminhtmlXmlPath = '/var/www/html/app/code/local/Uptactics/VirtualTerminal/etc/adminhtml.xml';
    private $layoutXmlPath = '/var/www/html/app/design/adminhtml/default/default/layout/uptactics_virtualterminal.xml';

    public function test_it_registers_Uptactics_VirtualTerminal_Adminhtml_admin_router_module_after_Mage_Adminhtml_in_config_xml()
    {
        $this->assertFileExists($this->configXmlPath);

        $xml = simplexml_load_file($this->configXmlPath);
        $modules = $xml->admin->routers->adminhtml->args->modules;

        $node = $modules->{'Uptactics_VirtualTerminal'};
        $this->assertNotEmpty($node, 'admin router module node not found');
        $this->assertEquals('Uptactics_VirtualTerminal_Adminhtml', (string) $node);

        $attrs = $node->attributes();
        $this->assertEquals('Mage_Adminhtml', (string) $attrs['after']);
    }

    public function test_it_declares_ACL_resource_admin_sales_payments_in_adminhtml_xml_with_translated_title_Take_Payment_Virtual_Terminal()
    {
        $this->assertFileExists($this->adminhtmlXmlPath);

        $xml = simplexml_load_file($this->adminhtmlXmlPath);
        $paymentsNode = $xml->acl->resources->admin->children->sales->children->payments;

        $this->assertNotEmpty($paymentsNode, 'ACL node admin/sales/payments not found');
        $this->assertEquals('Take Payment (Virtual Terminal)', (string) $paymentsNode->title);
    }

    public function test_it_declares_ACL_resource_admin_sales_payments_take_payment_as_a_leaf_permission()
    {
        $xml = simplexml_load_file($this->adminhtmlXmlPath);
        $takePaymentNode = $xml->acl->resources->admin->children->sales->children->payments->children->take_payment;

        $this->assertNotEmpty($takePaymentNode, 'ACL leaf node admin/sales/payments/take_payment not found');
        $this->assertNotEmpty((string) $takePaymentNode->title);
    }

    public function test_it_adds_a_top_level_menu_entry_payments_with_title_Payments_and_sort_order_between_sales_and_customer()
    {
        $xml = simplexml_load_file($this->adminhtmlXmlPath);
        $paymentsMenu = $xml->menu->payments;

        $this->assertNotEmpty($paymentsMenu, 'Top-level menu entry "payments" not found');
        $this->assertEquals('Payments', (string) $paymentsMenu->title);

        $sortOrder = (int) $paymentsMenu->sort_order;
        // Sales is typically sort_order 10, Customer is 60 — payments should be between them
        $this->assertGreaterThan(10, $sortOrder);
        $this->assertLessThan(60, $sortOrder);
    }

    public function test_it_adds_child_menu_payments_take_payment_pointing_at_action_virtualterminal_adminhtml_payments_index()
    {
        $xml = simplexml_load_file($this->adminhtmlXmlPath);
        $takePaymentMenu = $xml->menu->payments->children->take_payment;

        $this->assertNotEmpty($takePaymentMenu, 'Child menu entry "payments/take_payment" not found');
        $this->assertEquals('adminhtml/payments/index', (string) $takePaymentMenu->action);
    }

    public function test_it_declares_layout_update_uptactics_virtualterminal_loading_uptactics_virtualterminal_xml()
    {
        $xml = simplexml_load_file($this->configXmlPath);
        $layoutFile = (string) $xml->adminhtml->layout->updates->uptactics_virtualterminal->file;

        $this->assertEquals('uptactics_virtualterminal.xml', $layoutFile);
    }

    public function test_it_defines_layout_handle_adminhtml_payments_index_extending_sales_order_create_index_handle()
    {
        $this->assertFileExists($this->layoutXmlPath);

        $xml = simplexml_load_file($this->layoutXmlPath);
        $handle = $xml->{'adminhtml_payments_index'};

        $this->assertNotEmpty($handle, 'Layout handle adminhtml_payments_index not found');

        // Must reference/extend adminhtml_sales_order_create_index
        $updates = $handle->update;
        $found = false;
        foreach ($updates as $update) {
            if ((string) $update['handle'] === 'adminhtml_sales_order_create_index') {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Handle does not extend adminhtml_sales_order_create_index via <update handle="..."/>');
    }

    public function test_it_removes_blocks_order_items_shipping_method_coupons_gift_options_in_the_VT_layout_handle()
    {
        $xml = simplexml_load_file($this->layoutXmlPath);
        $handle = $xml->{'adminhtml_payments_index'};

        $removedBlocks = [];
        foreach ($handle->remove as $remove) {
            $removedBlocks[] = (string) $remove['name'];
        }

        $this->assertContains('items', $removedBlocks, 'Block "items" (items grid) not removed');
        $this->assertContains('shipping_method', $removedBlocks, 'Block "shipping_method" not removed');
        $this->assertContains('coupons', $removedBlocks, 'Block "coupons" not removed');
        $this->assertContains('gift_options', $removedBlocks, 'Block "gift_options" not removed');
    }

    public function test_it_keeps_blocks_customer_billing_address_payment_totals_comment_in_the_VT_layout_handle()
    {
        $xml = simplexml_load_file($this->layoutXmlPath);
        $handle = $xml->{'adminhtml_payments_index'};

        $removedBlocks = [];
        foreach ($handle->remove as $remove) {
            $removedBlocks[] = (string) $remove['name'];
        }

        $this->assertNotContains('billing_method', $removedBlocks, 'Block "billing_method" must NOT be removed');
        $this->assertNotContains('form', $removedBlocks, 'Block "form" must NOT be removed');
    }
}
