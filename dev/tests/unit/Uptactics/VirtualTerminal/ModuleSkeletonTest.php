<?php

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class Uptactics_VirtualTerminal_ModuleSkeletonTest extends AbstractUptacticsTestCase
{
    private $moduleDeclarationPath = '/var/www/html/app/etc/modules/Uptactics_VirtualTerminal.xml';
    private $configXmlPath = '/var/www/html/app/code/local/Uptactics/VirtualTerminal/etc/config.xml';

    public function test_it_registers_Uptactics_VirtualTerminal_in_app_etc_modules_with_active_true_and_codePool_local()
    {
        $this->assertFileExists($this->moduleDeclarationPath);

        $xml = simplexml_load_file($this->moduleDeclarationPath);
        $module = $xml->modules->Uptactics_VirtualTerminal;

        $this->assertEquals('true', (string) $module->active);
        $this->assertEquals('local', (string) $module->codePool);
    }

    public function test_it_declares_module_version_1_0_0_in_etc_config_xml_modules_block()
    {
        $this->assertFileExists($this->configXmlPath);

        $xml = simplexml_load_file($this->configXmlPath);
        $version = (string) $xml->modules->Uptactics_VirtualTerminal->version;

        $this->assertEquals('1.0.0', $version);
    }

    public function test_it_declares_helper_namespace_uptactics_virtualterminal_pointing_to_Uptactics_VirtualTerminal_Helper()
    {
        $xml = simplexml_load_file($this->configXmlPath);
        $helperClass = (string) $xml->global->helpers->uptactics_virtualterminal->class;

        $this->assertEquals('Uptactics_VirtualTerminal_Helper', $helperClass);
    }

    public function test_it_declares_model_namespace_uptactics_virtualterminal_pointing_to_Uptactics_VirtualTerminal_Model()
    {
        $xml = simplexml_load_file($this->configXmlPath);
        $modelClass = (string) $xml->global->models->uptactics_virtualterminal->class;

        $this->assertEquals('Uptactics_VirtualTerminal_Model', $modelClass);
    }

    public function test_it_declares_block_namespace_uptactics_virtualterminal_pointing_to_Uptactics_VirtualTerminal_Block()
    {
        $xml = simplexml_load_file($this->configXmlPath);
        $blockClass = (string) $xml->global->blocks->uptactics_virtualterminal->class;

        $this->assertEquals('Uptactics_VirtualTerminal_Block', $blockClass);
    }

    public function test_it_declares_resource_setup_uptactics_virtualterminal_setup_wired_to_the_module()
    {
        $xml = simplexml_load_file($this->configXmlPath);
        $setupModule = (string) $xml->global->resources->uptactics_virtualterminal_setup->setup->module;

        $this->assertEquals('Uptactics_VirtualTerminal', $setupModule);
    }

    public function test_Mage_helper_uptactics_virtualterminal_returns_Uptactics_VirtualTerminal_Helper_Data_instance_after_cache_flush()
    {
        $helper = Mage::helper('uptactics_virtualterminal');

        $this->assertInstanceOf('Uptactics_VirtualTerminal_Helper_Data', $helper);
    }
}
