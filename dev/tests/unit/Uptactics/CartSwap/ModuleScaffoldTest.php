<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\CartSwap;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class ModuleScaffoldTest extends AbstractUptacticsTestCase
{
    private const MODULE = 'Uptactics_CartSwap';

    public function testItDeclaresModuleAsActiveInAppEtcModulesXml(): void
    {
        $xml = $this->getModuleEnableXml(self::MODULE);
        $active = (string) $xml->modules->{self::MODULE}->active;
        $this->assertSame('true', $active);
    }

    public function testItDeclaresCorrectModuleVersionInConfigXml(): void
    {
        $xml = $this->getModuleEtcXml(self::MODULE);
        $version = (string) $xml->modules->{self::MODULE}->version;
        $this->assertSame('1.0.4', $version);
    }

    public function test_it_declares_version_1_0_4_in_module_config_xml(): void
    {
        $xml = $this->getModuleEtcXml(self::MODULE);
        $version = (string) $xml->modules->{self::MODULE}->version;
        $this->assertSame('1.0.4', $version);
    }

    public function testItDeclaresUptacticsCartswapSetupResourceWithCoreSetupConnection(): void
    {
        $xml = $this->getModuleEtcXml(self::MODULE);
        $setup = $xml->global->resources->uptactics_cartswap_setup;
        $this->assertNotEmpty($setup, 'uptactics_cartswap_setup resource missing');
        $this->assertSame('Uptactics_CartSwap', (string) $setup->setup->module);
        $this->assertSame('core_setup', (string) $setup->connection->use);
    }

    public function testItDeclaresHelperClassPrefixInConfigXml(): void
    {
        $xml = $this->getModuleEtcXml(self::MODULE);
        $class = (string) $xml->global->helpers->uptactics_cartswap->class;
        $this->assertSame('Uptactics_CartSwap_Helper', $class);
    }

    public function testItDeclaresModelClassPrefixInConfigXml(): void
    {
        $xml = $this->getModuleEtcXml(self::MODULE);
        $class = (string) $xml->global->models->uptactics_cartswap->class;
        $this->assertSame('Uptactics_CartSwap_Model', $class);
    }

    public function testItDeclaresResourceModelClassPrefixInConfigXml(): void
    {
        $xml = $this->getModuleEtcXml(self::MODULE);
        $class = (string) $xml->global->models->uptactics_cartswap_resource->class;
        $this->assertSame('Uptactics_CartSwap_Model_Resource', $class);
    }

    public function testItDeclaresBlockClassPrefixUptacticsCartswapInConfigXml(): void
    {
        $xml = $this->getModuleEtcXml(self::MODULE);
        $class = (string) $xml->global->blocks->uptactics_cartswap->class;
        $this->assertSame('Uptactics_CartSwap_Block', $class);
    }

    public function testItMapsResourceEntityTablesRuleAndRuleWebsiteInConfigXml(): void
    {
        $xml = $this->getModuleEtcXml(self::MODULE);
        $entities = $xml->global->models->uptactics_cartswap_resource->entities;
        $this->assertSame('uptactics_cartswap_rule', (string) $entities->rule->table);
        $this->assertSame('uptactics_cartswap_rule_website', (string) $entities->rule_website->table);
        // rule_trigger entity was removed in 1.0.2 — conditions tree replaces the flat trigger list.
        $this->assertEmpty(
            $entities->rule_trigger,
            'rule_trigger entity must be removed in 1.0.2',
        );
    }

    public function testHelperDataPhpExistsAndExtendsMageCoreHelperAbstract(): void
    {
        $path = static::$rootDir . 'app/code/local/Uptactics/CartSwap/Helper/Data.php';
        $this->assertFileExists($path);
        require_once $path;
        $this->assertTrue(class_exists('Uptactics_CartSwap_Helper_Data'));
        $this->assertInstanceOf(
            \Mage_Core_Helper_Abstract::class,
            new \Uptactics_CartSwap_Helper_Data()
        );
    }

    public function testAbstractUptacticsTestCaseExistsUnderDevTestsUnitUptacticsSupportAndIsLoadableByThePhpunitUnitSuite(): void
    {
        $path = static::$rootDir . 'dev/tests/unit/Uptactics/_support/AbstractUptacticsTestCase.php';
        $this->assertFileExists($path);
        $this->assertTrue(class_exists(\OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase::class));
    }
}
