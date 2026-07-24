<?php
declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\Autorelated;

use OpenMage\Tests\Unit\Uptactics\Support\AbstractUptacticsTestCase;

class AbsenceSentinelsTest extends AbstractUptacticsTestCase
{
    public function test_it_has_no_Uptactics_RelatedShipping_module_directory(): void
    {
        $this->assertDirectoryDoesNotExist(
            $this->path('app/code/local/Uptactics/RelatedShipping')
        );
    }

    public function test_it_has_no_Uptactics_RelatedShipping_module_declaration_xml(): void
    {
        $this->assertFileDoesNotExist(
            $this->path('app/etc/modules/Uptactics_RelatedShipping.xml')
        );
    }

    public function test_it_leaves_the_local_ShipperHQ_ShipperMapper_free_of_the_ticket_326_patch(): void
    {
        $mapperPath = $this->path('app/code/local/Shipperhq/Shipper/Model/Carrier/Convert/ShipperMapper.php');

        if (!file_exists($mapperPath)) {
            $this->markTestSkipped('Local ShipperMapper.php does not exist — nothing to check.');
        }

        $content = (string) file_get_contents($mapperPath);

        $this->assertStringNotContainsString(
            'Ticket #326 patch',
            $content,
            'ShipperMapper must not contain the Ticket #326 patch marker'
        );
        $this->assertStringNotContainsString(
            'Uptactics_RelatedShipping_Helper_Item',
            $content,
            'ShipperMapper must not reference Uptactics_RelatedShipping_Helper_Item'
        );
        $this->assertStringNotContainsString(
            'getShippingOverride',
            $content,
            'ShipperMapper must not reference getShippingOverride'
        );
    }

    public function test_it_has_no_accessory_options_migration_shell_script(): void
    {
        $this->assertFileDoesNotExist(
            $this->path('shell/migrate_accessory_options_to_related.php')
        );
    }

    public function test_it_has_no_Autorelated_Migration_helper(): void
    {
        $this->assertFileDoesNotExist(
            $this->path('app/code/local/Uptactics/Autorelated/Helper/Migration.php')
        );
    }

    public function test_it_has_no_accessory_required_JS_gate_file(): void
    {
        $this->assertFileDoesNotExist(
            $this->path('skin/frontend/rwd/nto/js/uptactics/accessory-required.js')
        );
    }

    public function test_it_has_no_data_accessory_required_qty_attribute_in_the_addtocart_template(): void
    {
        $templatePath = $this->path('app/design/frontend/rwd/nto/template/catalog/product/view/addtocart.phtml');

        if (!file_exists($templatePath)) {
            $this->markTestSkipped('addtocart.phtml does not exist — nothing to check.');
        }

        $content = (string) file_get_contents($templatePath);

        $this->assertStringNotContainsString(
            'data-accessory-required-qty',
            $content,
            'addtocart.phtml must not contain data-accessory-required-qty'
        );
    }
}
