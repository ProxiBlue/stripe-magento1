<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics;

use PHPUnit\Framework\TestCase;

abstract class AbstractUptacticsTestCase extends TestCase
{
    protected static string $rootDir = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::$rootDir = realpath(__DIR__ . '/../../../../../') . '/';
        if (!class_exists('Mage')) {
            require_once static::$rootDir . 'app/Mage.php';
        }
        \Mage::app('default');
    }

    protected function getModuleEtcXml(string $module): \SimpleXMLElement
    {
        $vendor = strstr($module, '_', true);
        $name = substr(strstr($module, '_'), 1);
        $path = static::$rootDir . "app/code/local/{$vendor}/{$name}/etc/config.xml";
        $this->assertFileExists($path, "config.xml missing for {$module}");
        return simplexml_load_file($path);
    }

    protected function getModuleEnableXml(string $module): \SimpleXMLElement
    {
        $path = static::$rootDir . "app/etc/modules/{$module}.xml";
        $this->assertFileExists($path, "enable XML missing for {$module}");
        return simplexml_load_file($path);
    }
}
