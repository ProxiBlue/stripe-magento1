<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\StripeReCaptchaBypass;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;
use Mage;
use Varien_Event_Observer;
use Varien_Event;
use Varien_Object;
use Mage_Core_Controller_Varien_Action;
use Mage_Core_Controller_Request_Http;

class ObserverTest extends AbstractUptacticsTestCase
{
    private function makeObserverEvent(string $fullActionName): Varien_Event_Observer
    {
        $controllerAction = $this->getMockBuilder(Mage_Core_Controller_Varien_Action::class)
            ->disableOriginalConstructor()
            ->setMethods(['getFullActionName'])
            ->getMock();

        $controllerAction->method('getFullActionName')
            ->willReturn($fullActionName);

        $event = new Varien_Object(['controller_action' => $controllerAction]);

        $observer = new Varien_Event_Observer();
        $observer->setEvent($event);

        return $observer;
    }

    private function makeRequest(array $postData): Mage_Core_Controller_Request_Http
    {
        $request = $this->getMockBuilder('Mage_Core_Controller_Request_Http')
            ->disableOriginalConstructor()
            ->setMethods(['getParam', 'getPost', 'getParams'])
            ->getMock();

        $request->method('getParam')->willReturnCallback(function ($key, $default = null) use ($postData) {
            return $postData[$key] ?? $default;
        });

        $request->method('getPost')->willReturnCallback(function ($key = null, $default = null) use ($postData) {
            if ($key === null) {
                return $postData;
            }

            return $postData[$key] ?? $default;
        });

        $request->method('getParams')->willReturn($postData);

        return $request;
    }

    protected function tearDown(): void
    {
        Mage::app()->setRequest(new Mage_Core_Controller_Request_Http());
    }

    /**
     * @test
     */
    public function it_does_NOT_trigger_reCAPTCHA_verify_when_POST_contains_payment_cc_saved_not_equal_new_card_server_side_gate_in_Uptactics_Stripe_observer_override()
    {
        $postData = [
            'payment' => [
                'cc_saved' => 'pm_test123:visa:4242',
                'method'   => 'stripe_payments',
            ],
        ];

        Mage::app()->setRequest($this->makeRequest($postData));

        $observer = $this->makeObserverEvent('checkout_onepage_savePayment');

        $sut = $this->getMockBuilder('Uptactics_StripeReCaptchaBypass_Model_Observer')
            ->setMethods(['callParentServerVerify'])
            ->getMock();

        $sut->expects($this->never())
            ->method('callParentServerVerify');

        $sut->serverVerify($observer);
    }

    /**
     * @test
     */
    public function it_DOES_trigger_reCAPTCHA_verify_when_POST_is_a_new_card_submit_cc_stripejs_token_present_cc_saved_absent_or_equal_new_card()
    {
        $postData = [
            'payment' => [
                'cc_saved'          => 'new_card',
                'cc_stripejs_token' => 'pm_card_visa',
                'method'            => 'stripe_payments',
            ],
        ];

        Mage::app()->setRequest($this->makeRequest($postData));

        $observer = $this->makeObserverEvent('checkout_onepage_savePayment');

        $sut = $this->getMockBuilder('Uptactics_StripeReCaptchaBypass_Model_Observer')
            ->setMethods(['callParentServerVerify'])
            ->getMock();

        $sut->expects($this->once())
            ->method('callParentServerVerify')
            ->with($observer);

        $sut->serverVerify($observer);
    }

    /**
     * @test
     */
    public function it_does_NOT_skip_parent_CAPTCHA_verify_for_customer_account_loginPost_when_payment_cc_saved_is_present()
    {
        $postData = [
            'payment' => [
                'cc_saved' => 'pm_test_bypass_attempt',
            ],
            'email'    => 'attacker@example.com',
            'password' => 'secret',
        ];

        Mage::app()->setRequest($this->makeRequest($postData));

        $observer = $this->makeObserverEvent('customer_account_loginPost');

        $sut = $this->getMockBuilder('Uptactics_StripeReCaptchaBypass_Model_Observer')
            ->setMethods(['callParentServerVerify'])
            ->getMock();

        $sut->expects($this->once())
            ->method('callParentServerVerify')
            ->with($observer);

        $sut->serverVerify($observer);
    }

    /**
     * @test
     */
    public function it_does_NOT_skip_parent_CAPTCHA_verify_for_customer_account_createpost_when_payment_cc_saved_is_present()
    {
        $postData = [
            'payment' => [
                'cc_saved' => 'pm_x',
            ],
        ];

        Mage::app()->setRequest($this->makeRequest($postData));

        $observer = $this->makeObserverEvent('customer_account_createpost');

        $sut = $this->getMockBuilder('Uptactics_StripeReCaptchaBypass_Model_Observer')
            ->setMethods(['callParentServerVerify'])
            ->getMock();

        $sut->expects($this->once())
            ->method('callParentServerVerify')
            ->with($observer);

        $sut->serverVerify($observer);
    }

    /**
     * @test
     */
    public function it_does_NOT_skip_parent_CAPTCHA_verify_for_review_product_post_when_payment_cc_saved_is_present()
    {
        $postData = [
            'payment' => [
                'cc_saved' => 'pm_x',
            ],
        ];

        Mage::app()->setRequest($this->makeRequest($postData));

        $observer = $this->makeObserverEvent('review_product_post');

        $sut = $this->getMockBuilder('Uptactics_StripeReCaptchaBypass_Model_Observer')
            ->setMethods(['callParentServerVerify'])
            ->getMock();

        $sut->expects($this->once())
            ->method('callParentServerVerify')
            ->with($observer);

        $sut->serverVerify($observer);
    }

    /**
     * @test
     */
    public function it_does_NOT_skip_parent_CAPTCHA_verify_for_contacts_index_post_when_payment_cc_saved_is_present()
    {
        $postData = [
            'payment' => [
                'cc_saved' => 'pm_x',
            ],
        ];

        Mage::app()->setRequest($this->makeRequest($postData));

        $observer = $this->makeObserverEvent('contacts_index_post');

        $sut = $this->getMockBuilder('Uptactics_StripeReCaptchaBypass_Model_Observer')
            ->setMethods(['callParentServerVerify'])
            ->getMock();

        $sut->expects($this->once())
            ->method('callParentServerVerify')
            ->with($observer);

        $sut->serverVerify($observer);
    }

    /**
     * @test
     */
    public function it_wires_the_observer_rewrite_via_Uptactics_StripeReCaptchaBypass_etc_config_xml_and_stays_inactive_by_default()
    {
        $projectRoot = dirname(__DIR__, 4);
        $configXml   = $projectRoot . '/app/code/local/Uptactics/StripeReCaptchaBypass/etc/config.xml';
        $moduleXml   = $projectRoot . '/app/etc/modules/Uptactics_StripeReCaptchaBypass.xml';

        $this->assertFileExists($configXml, 'Uptactics_StripeReCaptchaBypass/etc/config.xml must exist');
        $this->assertFileExists($moduleXml, 'app/etc/modules/Uptactics_StripeReCaptchaBypass.xml must exist');

        $config = simplexml_load_file($configXml);
        $rewriteNode = $config->global->models->recaptcha->rewrite->observer ?? null;

        $this->assertNotNull(
            $rewriteNode,
            'config.xml must declare <models><recaptcha><rewrite><observer> rewrite node'
        );

        $this->assertEquals(
            'Uptactics_StripeReCaptchaBypass_Model_Observer',
            (string) $rewriteNode,
            '<observer> rewrite must point to Uptactics_StripeReCaptchaBypass_Model_Observer'
        );

        $module = simplexml_load_file($moduleXml);
        $this->assertEquals(
            'false',
            (string) $module->modules->Uptactics_StripeReCaptchaBypass->active,
            'Uptactics_StripeReCaptchaBypass must be inactive by default (opt-in only when Meetanshi_InvisibleCaptcha is installed)'
        );
    }
}
