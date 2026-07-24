<?php
declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\Autorelated\Admin;

use OpenMage\Tests\Unit\Uptactics\Support\AbstractUptacticsTestCase;

class AccessoryRoleAdminTest extends AbstractUptacticsTestCase
{
    private const SOURCE_FILE = 'app/code/local/Uptactics/Autorelated/Model/Source/AccessoryRole.php';
    private const RELATED_BLOCK_FILE = 'app/code/local/Uptactics/Autorelated/Block/Adminhtml/Blocks/Product/Edit/Tab/Related.php';
    private const CONTROLLER_FILE = 'app/code/local/Uptactics/Autorelated/controllers/Adminhtml/Awautorelated/ProductblockController.php';

    public function test_it_exposes_an_accessory_role_source_model_with_stand_band_riser_extension_and_empty_options(): void
    {
        $src = $this->readFile(self::SOURCE_FILE);

        $this->assertStringContainsString('stand', $src);
        $this->assertStringContainsString('band', $src);
        $this->assertStringContainsString('riser', $src);
        $this->assertStringContainsString('extension', $src);
        $this->assertStringContainsString("'value' => ''", $src, 'Empty option must exist');
        $this->assertStringContainsString('toOptionArray', $src);
    }

    public function test_it_adds_an_accessory_role_select_to_the_related_block_Other_fieldset(): void
    {
        $src = $this->readFile(self::RELATED_BLOCK_FILE);

        $this->assertStringContainsString('accessory_role', $src);
        $this->assertStringContainsString('addField', $src);
        $this->assertStringContainsString('other', $src, 'Must reference the Other fieldset');
    }

    public function test_it_does_not_add_an_inherit_parent_shipping_field_to_the_admin_form(): void
    {
        $src = $this->readFile(self::RELATED_BLOCK_FILE);

        $this->assertStringNotContainsString(
            'inherit_parent_shipping',
            $src,
            'Related block must not add inherit_parent_shipping field'
        );
    }

    public function test_it_persists_a_valid_accessory_role_on_block_save(): void
    {
        $src = $this->readFile(self::CONTROLLER_FILE);

        $this->assertStringContainsString('accessory_role', $src, 'Controller must handle accessory_role');
        $this->assertStringContainsString('setData', $src, 'Controller must persist data via setData');
        $this->assertStringContainsString('toOptionArray', $src, 'Controller must validate against source model');
    }

    public function test_it_coerces_an_invalid_accessory_role_to_empty_string(): void
    {
        $src = $this->readFile(self::CONTROLLER_FILE);

        $this->assertStringContainsString(
            "in_array",
            $src,
            'Controller must validate accessory_role using in_array'
        );
        $this->assertMatchesRegularExpression(
            "/role\s*=\s*['\"][\s]*['\"];/",
            $src,
            'Controller must coerce invalid role to empty string'
        );
    }

    public function test_it_does_not_persist_inherit_parent_shipping_on_block_save(): void
    {
        $src = $this->readFile(self::CONTROLLER_FILE);

        $this->assertStringNotContainsString(
            'inherit_parent_shipping',
            $src,
            'Controller must not persist inherit_parent_shipping'
        );
    }
}
