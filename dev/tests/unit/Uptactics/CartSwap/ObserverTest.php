<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\CartSwap;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class ObserverTest extends AbstractUptacticsTestCase
{
    private const MODULE = 'Uptactics_CartSwap';

    public function test_it_registers_observer_on_controller_action_predispatch_checkout_cart_add_in_config_xml(): void
    {
        $xml = $this->getModuleEtcXml(self::MODULE);
        $observer = $xml->frontend->events
            ->controller_action_predispatch_checkout_cart_add
            ->observers
            ->uptactics_cartswap_predispatch;

        $this->assertNotEmpty($observer, 'observer node missing in config.xml');
        $this->assertSame('singleton', (string) $observer->type);
        $this->assertSame('uptactics_cartswap/observer', (string) $observer->class);
        $this->assertSame('predispatchCartAdd', (string) $observer->method);
    }

    public function test_it_calls_validator_process_with_request_quote_and_website_id(): void
    {
        $request = $this->getMockBuilder(\Mage_Core_Controller_Request_Http::class)
            ->disableOriginalConstructor()
            ->getMock();

        $quote = $this->getMockBuilder(\Mage_Sales_Model_Quote::class)
            ->disableOriginalConstructor()
            ->getMock();

        $processArgs = [];
        $captureRef = &$processArgs;
        $validator = new class($captureRef) extends \Uptactics_CartSwap_Model_Rule_Validator {
            private $captureRef;
            public function __construct(&$captureRef) { $this->captureRef = &$captureRef; }
            public function process($request, $quote, $websiteId): void
            {
                $this->captureRef = [$request, $quote, $websiteId];
            }
        };

        $websiteId = \Mage::app()->getStore()->getWebsiteId();

        $controllerAction = $this->getMockBuilder(\Mage_Core_Controller_Varien_Action::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getRequest'])
            ->getMock();
        $controllerAction->method('getRequest')->willReturn($request);

        $event = $this->getMockBuilder(\Varien_Event::class)
            ->addMethods(['getControllerAction'])
            ->getMock();
        $event->method('getControllerAction')->willReturn($controllerAction);

        $observerObj = $this->getMockBuilder(\Varien_Event_Observer::class)
            ->onlyMethods(['getEvent'])
            ->getMock();
        $observerObj->method('getEvent')->willReturn($event);

        $observer = new class($validator, $quote) extends \Uptactics_CartSwap_Model_Observer {
            private \Uptactics_CartSwap_Model_Rule_Validator $validator;
            private \Mage_Sales_Model_Quote $quote;
            public function __construct(
                \Uptactics_CartSwap_Model_Rule_Validator $validator,
                \Mage_Sales_Model_Quote $quote
            ) {
                $this->validator = $validator;
                $this->quote = $quote;
            }
            protected function _getValidator(): \Uptactics_CartSwap_Model_Rule_Validator
            {
                return $this->validator;
            }
            protected function _getQuote(): \Mage_Sales_Model_Quote
            {
                return $this->quote;
            }
        };

        $observer->predispatchCartAdd($observerObj);

        $this->assertCount(3, $processArgs, 'validator process must be called with 3 args');
        $this->assertSame($request, $processArgs[0]);
        $this->assertSame($quote, $processArgs[1]);
        $this->assertSame($websiteId, $processArgs[2]);
    }

    public function test_it_does_not_throw_when_validator_is_a_no_op(): void
    {
        $request = $this->getMockBuilder(\Mage_Core_Controller_Request_Http::class)
            ->disableOriginalConstructor()
            ->getMock();

        $quote = $this->getMockBuilder(\Mage_Sales_Model_Quote::class)
            ->disableOriginalConstructor()
            ->getMock();

        $validator = new class extends \Uptactics_CartSwap_Model_Rule_Validator {
            public function process($request, $quote, $websiteId): void
            {
                throw new \RuntimeException('validator_blew_up');
            }
        };

        $controllerAction = $this->getMockBuilder(\Mage_Core_Controller_Varien_Action::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getRequest'])
            ->getMock();
        $controllerAction->method('getRequest')->willReturn($request);

        $event = $this->getMockBuilder(\Varien_Event::class)
            ->addMethods(['getControllerAction'])
            ->getMock();
        $event->method('getControllerAction')->willReturn($controllerAction);

        $observerObj = $this->getMockBuilder(\Varien_Event_Observer::class)
            ->onlyMethods(['getEvent'])
            ->getMock();
        $observerObj->method('getEvent')->willReturn($event);

        $observer = new class($validator, $quote) extends \Uptactics_CartSwap_Model_Observer {
            private \Uptactics_CartSwap_Model_Rule_Validator $validator;
            private \Mage_Sales_Model_Quote $quote;
            public function __construct(
                \Uptactics_CartSwap_Model_Rule_Validator $validator,
                \Mage_Sales_Model_Quote $quote
            ) {
                $this->validator = $validator;
                $this->quote = $quote;
            }
            protected function _getValidator(): \Uptactics_CartSwap_Model_Rule_Validator
            {
                return $this->validator;
            }
            protected function _getQuote(): \Mage_Sales_Model_Quote
            {
                return $this->quote;
            }
        };

        $threw = false;
        try {
            $observer->predispatchCartAdd($observerObj);
        } catch (\Throwable $e) {
            $threw = true;
        }

        $this->assertFalse($threw, 'observer must not propagate exceptions from validator');
    }

    public function test_Observer_class_exists_and_is_loadable_via_Mage_getModel(): void
    {
        $instance = \Mage::getModel('uptactics_cartswap/observer');
        $this->assertInstanceOf(\Uptactics_CartSwap_Model_Observer::class, $instance);
    }
}
