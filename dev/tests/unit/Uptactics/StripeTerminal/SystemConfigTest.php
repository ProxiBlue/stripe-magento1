<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\StripeTerminal;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class SystemConfigTest extends AbstractUptacticsTestCase
{
    private static string $systemXmlPath = '';
    private static string $adminhtmlXmlPath = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$systemXmlPath = static::$rootDir . 'app/code/local/Uptactics/StripeTerminal/etc/system.xml';
        self::$adminhtmlXmlPath = static::$rootDir . 'app/code/local/Uptactics/StripeTerminal/etc/adminhtml.xml';
    }

    private function systemXml(): \SimpleXMLElement
    {
        $this->assertFileExists(self::$systemXmlPath);
        return simplexml_load_file(self::$systemXmlPath);
    }

    private function adminhtmlXml(): \SimpleXMLElement
    {
        $this->assertFileExists(self::$adminhtmlXmlPath);
        return simplexml_load_file(self::$adminhtmlXmlPath);
    }

    public function test_it_defines_a_stripeterminal_config_section_with_a_general_group(): void
    {
        $xml = $this->systemXml();
        $section = $xml->sections->stripeterminal;
        $this->assertNotEmpty($section, 'stripeterminal section missing from system.xml');
        $group = $section->groups->general;
        $this->assertNotEmpty($group, 'general group missing from stripeterminal section');
    }

    public function test_it_defines_a_payment_link_url_field_in_the_general_group(): void
    {
        $xml = $this->systemXml();
        $field = $xml->sections->stripeterminal->groups->general->fields->payment_link_url;
        $this->assertNotEmpty($field, 'payment_link_url field missing from general group');
        $this->assertSame('text', (string) $field->frontend_type);
    }

    public function test_it_scopes_the_payment_link_url_field_to_default_scope_only(): void
    {
        $xml = $this->systemXml();
        $field = $xml->sections->stripeterminal->groups->general->fields->payment_link_url;
        $this->assertNotEmpty($field, 'payment_link_url field missing');
        $this->assertSame('1', (string) $field->show_in_default, 'show_in_default must be 1');
        $this->assertSame('0', (string) $field->show_in_website, 'show_in_website must be 0');
        $this->assertSame('0', (string) $field->show_in_store, 'show_in_store must be 0');
    }

    public function test_it_declares_an_acl_resource_for_the_stripeterminal_config_section(): void
    {
        $xml = $this->adminhtmlXml();
        $resource = $xml->acl->resources->admin->children->system->children->config->children->stripeterminal;
        $this->assertNotEmpty($resource, 'stripeterminal ACL resource missing from adminhtml.xml');
        $this->assertSame('Stripe Terminal', (string) $resource->title);
    }
}
