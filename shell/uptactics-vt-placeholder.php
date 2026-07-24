<?php

require_once __DIR__ . '/abstract.php';

class Uptactics_Shell_VtPlaceholder extends Mage_Shell_Abstract
{
    public function run()
    {
        if ($this->getArg('h') || $this->getArg('help')) {
            echo $this->usageHelp();
            return;
        }

        $helper = Mage::helper('uptactics_virtualterminal');
        $sku = Uptactics_VirtualTerminal_Helper_Data::PLACEHOLDER_SKU;

        if ($this->getArg('check')) {
            $p = $helper->loadPlaceholderProduct();
            if ($p) {
                fwrite(STDOUT, sprintf("OK: %s exists (id=%d)\n", $sku, $p->getId()));
                exit(0);
            }
            fwrite(STDERR, sprintf("MISSING: %s not found. Run: php shell/uptactics-vt-placeholder.php --create\n", $sku));
            exit(1);
        }

        if ($this->getArg('create')) {
            try {
                $p = $helper->ensurePlaceholderProduct();
                fwrite(STDOUT, sprintf("OK: %s ready (id=%d)\n", $sku, $p->getId()));
                exit(0);
            } catch (Exception $e) {
                fwrite(STDERR, "FAILED: " . $e->getMessage() . "\n");
                exit(2);
            }
        }

        echo $this->usageHelp();
    }

    public function usageHelp()
    {
        return <<<USAGE
Usage: php -f uptactics-vt-placeholder.php -- [options]

  --check     Report whether the MANUAL_PAYMENT placeholder product exists
  --create    Create the placeholder product if missing (idempotent)
  --help      This help

Exit codes: 0=ok, 1=missing (--check), 2=create failed


USAGE;
    }
}

$shell = new Uptactics_Shell_VtPlaceholder();
$shell->run();
