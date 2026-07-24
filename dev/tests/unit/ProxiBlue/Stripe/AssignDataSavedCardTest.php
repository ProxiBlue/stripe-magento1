<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\ProxiBlue\Stripe;

use OpenMage\Tests\Unit\ProxiBlue\AbstractProxiBlueTestCase;
use Mage;
use Stripe_Payments_Model_Method;
use Mage_Payment_Model_Info;

class AssignDataSavedCardTest extends AbstractProxiBlueTestCase
{
    private function makeMethodWithStubInfo(): Stripe_Payments_Model_Method
    {
        $info = $this->getMockBuilder(Mage_Payment_Model_Info::class)
            ->disableOriginalConstructor()
            ->setMethods(['setAdditionalInformation', 'getAdditionalInformation'])
            ->getMock();

        $stored = [];

        $info->method('setAdditionalInformation')->willReturnCallback(
            function ($key, $value) use (&$stored, $info) {
                $stored[$key] = $value;

                return $info;
            }
        );

        $info->method('getAdditionalInformation')->willReturnCallback(
            function ($key = null) use (&$stored) {
                if ($key === null) {
                    return $stored;
                }

                return $stored[$key] ?? null;
            }
        );

        $sut = $this->getMockBuilder('Stripe_Payments_Model_Method')
            ->disableOriginalConstructor()
            ->setMethods(['getInfoInstance', 'resetPaymentData'])
            ->getMock();

        $sut->method('getInfoInstance')->willReturn($info);
        $sut->method('resetPaymentData')->willReturn(null);

        return $sut;
    }

    /**
     * @test
     */
    public function it_does_NOT_hit_Method_assignData_EARLY_RETURN_branch_when_cc_saved_is_set_regression_check_on_baseline_finding()
    {
        $logFile = Mage::getBaseDir('var') . '/log/stripe_debug.log';

        if (file_exists($logFile)) {
            $baselineSize = filesize($logFile);
        } else {
            $baselineSize = 0;
        }

        $sut = $this->makeMethodWithStubInfo();

        $data = [
            'cc_saved'  => 'pm_test123:visa:4242',
            'cc_save'   => 0,
            'method'    => 'stripe_payments',
        ];

        $result = $sut->assignData($data);

        $this->assertSame($sut, $result, 'assignData() must return $this');

        $info = $sut->getInfoInstance();
        $token = $info->getAdditionalInformation('token');

        $this->assertEquals(
            'pm_test123',
            $token,
            'assignData() must set token from cc_saved[0] when cc_saved is set'
        );

        if (file_exists($logFile)) {
            $newContent = file_get_contents($logFile, false, null, $baselineSize);
            $this->assertStringNotContainsString(
                'EARLY RETURN',
                (string) $newContent,
                'assignData() must NOT log EARLY RETURN when cc_saved is a valid pm_ token'
            );
        }
    }
}
