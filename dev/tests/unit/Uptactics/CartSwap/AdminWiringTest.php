<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\CartSwap;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class AdminWiringTest extends AbstractUptacticsTestCase
{
    private function getAdminhtmlXml(): \SimpleXMLElement
    {
        $path = static::$rootDir . 'app/code/local/Uptactics/CartSwap/etc/adminhtml.xml';
        $this->assertFileExists($path, 'adminhtml.xml must exist');
        return simplexml_load_file($path);
    }

    private function getConfigXml(): \SimpleXMLElement
    {
        $path = static::$rootDir . 'app/code/local/Uptactics/CartSwap/etc/config.xml';
        $this->assertFileExists($path, 'config.xml must exist');
        return simplexml_load_file($path);
    }

    private function getLayoutXml(): \SimpleXMLElement
    {
        $path = static::$rootDir . 'app/design/adminhtml/default/default/layout/uptactics_cartswap.xml';
        $this->assertFileExists($path, 'layout XML must exist');
        return simplexml_load_file($path);
    }

    public function test_it_adminhtml_xml_declares_menu_item_under_catalog_parent(): void
    {
        $xml = $this->getAdminhtmlXml();
        $catalogChildren = $xml->menu->catalog->children;
        $this->assertNotEmpty($catalogChildren, 'menu/catalog/children must exist');

        $found = false;
        foreach ($catalogChildren->children() as $item) {
            $action = (string) $item->action;
            if (strpos($action, 'cartSwap_rule') !== false || strpos($action, 'cartswap_rule') !== false) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'menu must have a child under catalog with cartSwap_rule action');
    }

    public function test_it_adminhtml_xml_declares_ACL_resource_admin_catalog_uptactics_cartswap(): void
    {
        $xml = $this->getAdminhtmlXml();
        $catalogChildren = $xml->acl->resources->admin->children->catalog->children;
        $this->assertNotEmpty($catalogChildren, 'acl/resources/admin/children/catalog/children must exist');

        $found = false;
        foreach ($catalogChildren->children() as $resource) {
            $name = $resource->getName();
            if ($name === 'uptactics_cartswap') {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'ACL resource uptactics_cartswap must exist under admin/catalog');
    }

    public function test_it_config_xml_declares_admin_router_module_for_Uptactics_CartSwap_Adminhtml(): void
    {
        $xml = $this->getConfigXml();
        $modules = $xml->admin->routers->adminhtml->args->modules;
        $this->assertNotEmpty($modules, 'admin/routers/adminhtml/args/modules must exist in config.xml');

        $found = false;
        foreach ($modules->children() as $mod) {
            $value = (string) $mod;
            if (strpos($value, 'Uptactics_CartSwap_Adminhtml') !== false) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'admin router modules must declare Uptactics_CartSwap_Adminhtml');
    }

    public function test_it_layout_XML_file_exists_at_correct_adminhtml_theme_path(): void
    {
        $path = static::$rootDir . 'app/design/adminhtml/default/default/layout/uptactics_cartswap.xml';
        $this->assertFileExists($path, 'layout XML must exist at app/design/adminhtml/default/default/layout/uptactics_cartswap.xml');
    }

    public function test_it_layout_handle_cartswap_rule_index_sets_grid_container_block(): void
    {
        $xml = $this->getLayoutXml();
        $handle = $xml->adminhtml_cartswap_rule_index;
        $this->assertNotEmpty($handle, 'adminhtml_cartswap_rule_index handle must exist in layout XML');

        $found = false;
        foreach ($handle->reference as $ref) {
            if ((string) $ref['name'] === 'content') {
                foreach ($ref->block as $block) {
                    $type = (string) $block['type'];
                    if (strpos($type, 'uptactics_cartswap/adminhtml_rule') !== false) {
                        $found = true;
                        break 2;
                    }
                }
            }
        }
        $this->assertTrue($found, 'cartswap_rule_index must reference content and set adminhtml_rule block');
    }

    public function test_it_layout_handle_cartswap_rule_edit_sets_edit_container_block(): void
    {
        $xml = $this->getLayoutXml();

        $found = false;
        foreach (['adminhtml_cartswap_rule_edit', 'adminhtml_cartswap_rule_new'] as $handleName) {
            $handle = $xml->{$handleName};
            if (empty($handle)) {
                continue;
            }
            foreach ($handle->reference as $ref) {
                if ((string) $ref['name'] === 'content') {
                    foreach ($ref->block as $block) {
                        $type = (string) $block['type'];
                        if (strpos($type, 'uptactics_cartswap/adminhtml_rule_edit') !== false) {
                            $found = true;
                            break 3;
                        }
                    }
                }
            }
        }
        $this->assertTrue($found, 'cartswap_rule_edit or cartswap_rule_new must reference content with adminhtml_rule_edit block');
    }
}
