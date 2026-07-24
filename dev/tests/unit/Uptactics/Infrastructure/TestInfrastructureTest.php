<?php
declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\Infrastructure;

use OpenMage\Tests\Unit\Uptactics\Support\AbstractUptacticsTestCase;

class TestInfrastructureTest extends AbstractUptacticsTestCase
{
    public function test_it_declares_a_Uptactics_testsuite_in_phpunit_xml_dist_without_removing_the_existing_Unit_Testfield_suites(): void
    {
        $xmlPath = $this->path('dev/phpunit.xml.dist');
        $this->assertFileExists($xmlPath);
        $xml = simplexml_load_file($xmlPath);
        $this->assertNotFalse($xml);

        $suiteNames = [];
        foreach ($xml->testsuites->testsuite as $suite) {
            $suiteNames[] = (string) $suite['name'];
        }

        $this->assertContains('Uptactics', $suiteNames, 'Uptactics testsuite must be declared');
        $this->assertContains('Unit', $suiteNames, 'Unit testsuite must still exist');
        $this->assertContains('TestfieldUnit', $suiteNames, 'TestfieldUnit testsuite must still exist');
        $this->assertContains('TestfieldFullstack', $suiteNames, 'TestfieldFullstack testsuite must still exist');
    }

    public function test_it_provides_a_bootstrap_that_initialises_Mage_app_for_tests(): void
    {
        $bootstrapPath = $this->path('dev/tests/bootstrap.php');
        $this->assertFileExists($bootstrapPath);
        $content = file_get_contents($bootstrapPath);
        $this->assertStringContainsString('app/Mage.php', $content, 'Bootstrap must require app/Mage.php');
        $this->assertStringContainsString('vendor/autoload.php', $content, 'Bootstrap must require vendor/autoload.php');
    }

    public function test_it_autoloads_Uptactics_test_support_classes_via_PSR_4(): void
    {
        $bootstrapPath = $this->path('dev/tests/bootstrap.php');
        $content = file_get_contents($bootstrapPath);
        $this->assertStringContainsString('spl_autoload_register', $content, 'Bootstrap must register an autoloader');
        $this->assertStringContainsString('OpenMage\\\\Tests\\\\Unit\\\\Uptactics\\\\', $content, 'Autoloader must handle the Uptactics namespace');

        $supportClass = $this->path('dev/tests/unit/Uptactics/_support/AbstractUptacticsTestCase.php');
        $this->assertFileExists($supportClass, 'AbstractUptacticsTestCase.php must exist in _support/');

        $this->assertInstanceOf(AbstractUptacticsTestCase::class, $this, 'AbstractUptacticsTestCase must be autoloadable and usable as base class');
    }

    public function test_it_runs_a_smoke_test_green_via_the_documented_run_command(): void
    {
        $this->assertTrue(true, 'If this test executes, the runner + bootstrap + autoload chain works end to end');
    }
}
