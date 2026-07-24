<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\ProxiBlue\Support;

use PHPUnit\Framework\TestCase;

abstract class AbstractProxiBlueTestCase extends TestCase
{
    protected static $mageBooted = false;

    protected function repoRoot(): string
    {
        return realpath(__DIR__ . '/../../../../../../');
    }

    protected function path(string $relative): string
    {
        return rtrim($this->repoRoot(), '/') . '/' . ltrim($relative, '/');
    }

    protected function assertFileExistsAt(string $relative, string $message = ''): void
    {
        $this->assertFileExists(
            $this->path($relative),
            $message ?: "Expected file to exist: {$relative}"
        );
    }

    protected function readFile(string $relative): string
    {
        $full = $this->path($relative);
        $this->assertFileExists($full, "Cannot read missing file: {$relative}");
        return (string) file_get_contents($full);
    }

    protected static function bootMage(): void
    {
        if (self::$mageBooted) {
            return;
        }
        if (!class_exists('Mage', false)) {
            require_once dirname(__DIR__, 6) . '/app/Mage.php';
        }
        if (!\Mage::isInstalled()) {
            self::markTestSkippedStatic('Magento is not installed in this environment.');
        }
        \Mage::app('admin');
        self::$mageBooted = true;
    }

    protected static function markTestSkippedStatic(string $msg): void
    {
        throw new \PHPUnit\Framework\SkippedTestError($msg);
    }
}
