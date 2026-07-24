<?php
declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\Autorelated\Frontend;

use OpenMage\Tests\Unit\Uptactics\Support\AbstractUptacticsTestCase;

class AccessoryChooserTest extends AbstractUptacticsTestCase
{
    private const HELPER_FILE    = 'app/code/local/Uptactics/Autorelated/Helper/Accessory.php';
    private const BLOCK_FILE     = 'app/code/local/Uptactics/Autorelated/Block/Accessories.php';
    private const LAYOUT_FILE    = 'app/design/frontend/rwd/nto/layout/uptactics_autorelated.xml';
    private const CHOOSER_TMPL   = 'app/design/frontend/rwd/nto/template/uptactics_autorelated/accessories.phtml';
    private const PRODUCT_TMPL   = 'app/design/frontend/rwd/nto/template/aw_autorelated/blocks/product/product.phtml';
    private const VIEW_TMPL      = 'app/design/frontend/rwd/nto/template/catalog/product/view.phtml';

    public function test_it_resolves_accessory_blocks_filtered_by_non_empty_accessory_role_and_status_one(): void
    {
        $src = $this->readFile(self::HELPER_FILE);

        $this->assertStringContainsString(
            "addFieldToFilter('accessory_role', array('neq' => ''))",
            $src,
            'Helper must filter by non-empty accessory_role'
        );
        $this->assertStringContainsString(
            "addFieldToFilter('status', 1)",
            $src,
            'Helper must filter by status = 1'
        );
    }

    public function test_it_orders_accessory_blocks_by_priority_ascending(): void
    {
        $src = $this->readFile(self::HELPER_FILE);

        $this->assertStringContainsString(
            "setOrder('priority'",
            $src,
            'Helper must order by priority'
        );
        $this->assertStringContainsString(
            'SORT_ORDER_ASC',
            $src,
            'Helper must order ascending'
        );
    }

    public function test_it_renders_the_accessory_chooser_block_above_the_price_on_the_product_view(): void
    {
        $view   = $this->readFile(self::VIEW_TMPL);
        $layout = $this->readFile(self::LAYOUT_FILE);

        $this->assertStringContainsString(
            'uptactics_autorelated/accessories',
            $layout,
            'Layout XML must declare the uptactics_autorelated/accessories block'
        );

        $accessoryPos = strpos($view, 'product.info.accessories');
        $pricePos     = strpos($view, 'price-info');

        $this->assertNotFalse($accessoryPos, 'view.phtml must render the product.info.accessories child block');
        $this->assertNotFalse($pricePos, 'view.phtml must contain the price-info block');
        $this->assertLessThan(
            $pricePos,
            $accessoryPos,
            'Accessory chooser reference must appear before price-info in view.phtml'
        );
    }

    public function test_it_renders_a_qty_input_and_add_to_cart_control_per_accessory(): void
    {
        $src = $this->readFile(self::PRODUCT_TMPL);

        $this->assertStringContainsString(
            'type="number"',
            $src,
            'Add-ons branch must include a qty number input'
        );
        $this->assertStringContainsString(
            'related_products[]',
            $src,
            'Add-ons branch must include the add-to-cart checkbox (related_products[])'
        );
    }

    public function test_it_does_not_emit_a_hidden_parent_sku_field(): void
    {
        $src = $this->readFile(self::PRODUCT_TMPL);

        $this->assertStringNotContainsString(
            'parent_sku',
            $src,
            'product.phtml must not emit a hidden parent_sku field'
        );
    }

    public function test_it_does_not_emit_a_hidden_parent_id_field(): void
    {
        $src = $this->readFile(self::PRODUCT_TMPL);

        $this->assertStringNotContainsString(
            'parent_id',
            $src,
            'product.phtml must not emit a hidden parent_id field'
        );
    }

    public function test_it_does_not_emit_a_data_accessory_required_qty_attribute(): void
    {
        $productTmpl = $this->readFile(self::PRODUCT_TMPL);
        $chooserTmpl = $this->readFile(self::CHOOSER_TMPL);

        $this->assertStringNotContainsString(
            'data-accessory-required-qty',
            $productTmpl,
            'product.phtml must not emit data-accessory-required-qty'
        );
        $this->assertStringNotContainsString(
            'data-accessory-required-qty',
            $chooserTmpl,
            'accessories.phtml must not emit data-accessory-required-qty'
        );
    }
}
