<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\CartSwap;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class DropConditionsTabTest extends AbstractUptacticsTestCase
{
    private static string $blockBase = '';
    private static string $layoutFile = '';
    private static string $adminEditTestFile = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$blockBase = static::$rootDir
            . 'app/code/local/Uptactics/CartSwap/Block/Adminhtml/Rule/Edit/';
        self::$layoutFile = static::$rootDir
            . 'app/design/adminhtml/default/default/layout/uptactics_cartswap.xml';
        self::$adminEditTestFile = static::$rootDir
            . 'dev/tests/unit/Uptactics/CartSwap/AdminEditFormTest.php';
    }

    public function test_it_confirms_Tab_Trigger_php_file_no_longer_exists_on_disk(): void
    {
        $this->assertFileDoesNotExist(
            self::$blockBase . 'Tab/Trigger.php',
            'Tab/Trigger.php must be deleted — conditions tab has been removed'
        );
    }

    public function test_it_does_not_include_setCanLoadRulesJs_in_the_adminhtml_cartswap_rule_edit_layout_handle(): void
    {
        $this->assertFileExists(self::$layoutFile, 'Layout XML file missing');
        $xml = simplexml_load_file(self::$layoutFile);
        $xml->registerXPathNamespace('l', 'urn:magento:layout');

        // Check no setCanLoadRulesJs action exists inside adminhtml_cartswap_rule_edit handle
        $content = file_get_contents(self::$layoutFile);
        $this->assertStringNotContainsString(
            'setCanLoadRulesJs',
            $content,
            'setCanLoadRulesJs must be removed from layout XML'
        );
        $this->assertStringNotContainsString(
            'setCanLoadExtJs',
            $content,
            'setCanLoadExtJs must be removed from layout XML'
        );
    }

    public function test_it_confirms_AdminEditFormTest_setUpBeforeClass_does_not_require_once_a_non_existent_Edit_Tab_Trigger_php(): void
    {
        $this->assertFileExists(self::$adminEditTestFile, 'AdminEditFormTest.php missing');
        $content = file_get_contents(self::$adminEditTestFile);
        $this->assertStringNotContainsString(
            "Edit/Tab/Trigger.php",
            $content,
            'AdminEditFormTest must not reference the deleted Edit/Tab/Trigger.php'
        );
    }

    public function test_it_confirms_AdminEditFormTest_test_it_tabs_block_registers_only_the_main_tab_asserts_trigger_section_is_NOT_in_tabIds(): void
    {
        $this->assertFileExists(self::$adminEditTestFile, 'AdminEditFormTest.php missing');
        $content = file_get_contents(self::$adminEditTestFile);
        $this->assertStringContainsString(
            'test_it_tabs_block_registers_only_the_main_tab',
            $content,
            'AdminEditFormTest must have test_it_tabs_block_registers_only_the_main_tab method'
        );
        $this->assertStringContainsString(
            'assertNotContains',
            $content,
            'AdminEditFormTest must use assertNotContains for trigger_section'
        );
        // Must NOT still have the old assertContains for trigger_section
        $this->assertStringNotContainsString(
            "assertContains('trigger_section'",
            $content,
            'Old assertContains for trigger_section must be gone'
        );
    }
}
