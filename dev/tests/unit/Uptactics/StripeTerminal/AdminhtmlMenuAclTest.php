<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\StripeTerminal;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class AdminhtmlMenuAclTest extends AbstractUptacticsTestCase
{
    private static string $adminhtmlXmlPath = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$adminhtmlXmlPath = static::$rootDir . 'app/code/local/Uptactics/StripeTerminal/etc/adminhtml.xml';
    }

    private function adminhtmlXml(): \SimpleXMLElement
    {
        $this->assertFileExists(self::$adminhtmlXmlPath);
        return simplexml_load_file(self::$adminhtmlXmlPath);
    }

    public function test_it_declares_a_top_level_payments_admin_menu_item_with_action_stripeterminal_adminhtml_terminal(): void
    {
        $xml = $this->adminhtmlXml();
        $menuItem = $xml->menu->stripeterminal;
        $this->assertNotEmpty($menuItem, 'stripeterminal menu node missing from adminhtml.xml');
        $this->assertSame('Payments', (string) $menuItem->title);
        $this->assertSame('stripeterminal/adminhtml_terminal', (string) $menuItem->action);
    }

    public function test_it_declares_an_acl_resource_matching_the_payments_menu_action(): void
    {
        $xml = $this->adminhtmlXml();
        $resource = $xml->acl->resources->admin->children->stripeterminal;
        $this->assertNotEmpty($resource, 'top-level stripeterminal ACL resource missing from adminhtml.xml');
        $this->assertSame('Payments', (string) $resource->title);
    }
}
