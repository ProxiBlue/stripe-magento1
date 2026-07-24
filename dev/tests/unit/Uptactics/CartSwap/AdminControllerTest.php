<?php

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Uptactics\CartSwap;

use OpenMage\Tests\Unit\Uptactics\AbstractUptacticsTestCase;

class AdminControllerTest extends AbstractUptacticsTestCase
{
    private static string $controllerFile = '';
    private static \Zend_Db_Adapter_Abstract $write;
    private static string $ruleTable = 'uptactics_cartswap_rule';
    private static string $websiteTable = 'uptactics_cartswap_rule_website';
    private array $ruleIdsToClean = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$controllerFile = static::$rootDir
            . 'app/code/local/Uptactics/CartSwap/controllers/Adminhtml/CartSwap/RuleController.php';
        if (file_exists(self::$controllerFile)) {
            require_once self::$controllerFile;
        }
        self::$write = \Mage::getSingleton('core/resource')->getConnection('core_write');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach ($this->ruleIdsToClean as $ruleId) {
            self::$write->delete(self::$websiteTable, ['rule_id = ?' => $ruleId]);
            self::$write->delete(self::$ruleTable, ['rule_id = ?' => $ruleId]);
        }
        $this->ruleIdsToClean = [];
        if (\Mage::registry('current_cartswap_rule')) {
            \Mage::unregister('current_cartswap_rule');
        }
    }

    private function makeControllerInstance(array $postData = [], array $getParams = []): object
    {
        $request = new \Mage_Core_Controller_Request_Http();
        foreach ($postData as $key => $value) {
            $request->setPost($key, $value);
        }
        foreach ($getParams as $key => $value) {
            $request->setParam($key, $value);
        }

        $response = new \Mage_Core_Controller_Response_Http();

        $controller = new class($request, $response) extends \Uptactics_CartSwap_Adminhtml_CartSwap_RuleController {
            public array $redirectCalls = [];
            public string $renderedBody = '';

            protected function _redirect($path, $arguments = [])
            {
                $this->redirectCalls[] = ['path' => $path, 'arguments' => $arguments];
            }

            public function loadLayout($handles = null, $generateBlocks = true, $generateXml = true)
            {
                return $this;
            }

            public function renderLayout($output = '')
            {
                return $this;
            }

            protected function _validateFormKey()
            {
                return true;
            }
        };

        return $controller;
    }

    private function makeRule(array $data = []): \Uptactics_CartSwap_Model_Rule
    {
        $rule = \Mage::getModel('uptactics_cartswap/rule');
        $rule->setData(array_merge([
            'name'            => 'Test Rule',
            'replacement_sku' => 'REPL-001',
            'is_active'       => 1,
            'sort_order'      => 0,
        ], $data));
        $rule->save();
        $this->ruleIdsToClean[] = (int) $rule->getId();
        return $rule;
    }

    public function test_it_controller_class_exists_and_extends_Mage_Adminhtml_Controller_Action(): void
    {
        $this->assertFileExists(self::$controllerFile);
        $this->assertTrue(class_exists('Uptactics_CartSwap_Adminhtml_CartSwap_RuleController'));
        $this->assertTrue(
            is_subclass_of(
                'Uptactics_CartSwap_Adminhtml_CartSwap_RuleController',
                'Mage_Adminhtml_Controller_Action',
            ),
        );
    }

    public function test_it_saveAction_persists_rule_name_and_replacement_sku(): void
    {
        $post = [
            'rule' => [
                'name'            => 'Controller Save Rule',
                'replacement_sku' => 'CTRL-SKU-01',
                'is_active'       => '1',
                'sort_order'      => '0',
            ],
        ];

        $controller = $this->makeControllerInstance($post);
        $controller->saveAction();

        $ruleId = (int) self::$write->fetchOne(
            'SELECT rule_id FROM ' . self::$ruleTable . ' WHERE name = ? AND replacement_sku = ?',
            ['Controller Save Rule', 'CTRL-SKU-01'],
        );

        $this->assertGreaterThan(0, $ruleId, 'Rule must be persisted to DB');
        $this->ruleIdsToClean[] = $ruleId;

        $loaded = \Mage::getModel('uptactics_cartswap/rule')->load($ruleId);
        $this->assertSame('Controller Save Rule', $loaded->getName());
        $this->assertSame('CTRL-SKU-01', $loaded->getReplacementSku());
    }

    public function test_it_saveAction_persists_website_ids_to_join_table(): void
    {
        $websiteId = (int) \Mage::getSingleton('core/resource')
            ->getConnection('core_read')
            ->fetchOne('SELECT website_id FROM core_website WHERE website_id > 0 LIMIT 1');
        $this->assertGreaterThan(0, $websiteId);

        $post = [
            'rule' => [
                'name'            => 'Website IDs Save Rule',
                'replacement_sku' => 'WEB-SKU-01',
                'is_active'       => '1',
                'sort_order'      => '0',
                'website_ids'     => [(string) $websiteId],
            ],
        ];

        $controller = $this->makeControllerInstance($post);
        $controller->saveAction();

        $ruleId = (int) self::$write->fetchOne(
            'SELECT rule_id FROM ' . self::$ruleTable . ' WHERE name = ?',
            ['Website IDs Save Rule'],
        );
        $this->assertGreaterThan(0, $ruleId);
        $this->ruleIdsToClean[] = $ruleId;

        $count = (int) \Mage::getSingleton('core/resource')
            ->getConnection('core_read')
            ->fetchOne(
                'SELECT COUNT(*) FROM ' . self::$websiteTable . ' WHERE rule_id = ? AND website_id = ?',
                [$ruleId, $websiteId],
            );

        $this->assertSame(1, $count);
    }

    public function test_it_deleteAction_removes_rule_and_redirects_to_index(): void
    {
        $rule = $this->makeRule(['name' => 'Rule To Delete']);
        $ruleId = (int) $rule->getId();

        $controller = $this->makeControllerInstance([], ['id' => $ruleId]);
        $controller->deleteAction();

        $exists = (int) self::$write->fetchOne(
            'SELECT COUNT(*) FROM ' . self::$ruleTable . ' WHERE rule_id = ?',
            [$ruleId],
        );
        $this->assertSame(0, $exists);

        $this->ruleIdsToClean = array_filter($this->ruleIdsToClean, fn($id) => $id !== $ruleId);

        $this->assertNotEmpty($controller->redirectCalls);
    }

    public function test_it_editAction_sets_current_cartswap_rule_in_registry(): void
    {
        $rule = $this->makeRule(['name' => 'Registry Edit Rule']);
        $ruleId = (int) $rule->getId();

        $controller = $this->makeControllerInstance([], ['id' => $ruleId]);
        $controller->editAction();

        $registeredRule = \Mage::registry('current_cartswap_rule');
        $this->assertNotNull($registeredRule, 'current_cartswap_rule must be set in registry');
        $this->assertInstanceOf(\Uptactics_CartSwap_Model_Rule::class, $registeredRule);
        $this->assertSame((string) $ruleId, (string) $registeredRule->getId());
    }

    public function test_it_saveAction_persists_parent_sku_from_POST(): void
    {
        $post = [
            'rule' => [
                'name'        => 'Parent SKU Save Rule',
                'replacement_sku' => 'REPL-PSKU-01',
                'is_active'   => '1',
                'sort_order'  => '0',
                'parent_sku'  => 'PARENT-001',
            ],
        ];

        $controller = $this->makeControllerInstance($post);
        $controller->saveAction();

        $ruleId = (int) self::$write->fetchOne(
            'SELECT rule_id FROM ' . self::$ruleTable . ' WHERE name = ?',
            ['Parent SKU Save Rule'],
        );
        $this->assertGreaterThan(0, $ruleId, 'Rule must be persisted');
        $this->ruleIdsToClean[] = $ruleId;

        $loaded = \Mage::getModel('uptactics_cartswap/rule')->load($ruleId);
        $this->assertSame('PARENT-001', $loaded->getParentSku());
    }

    public function test_it_saveAction_persists_accessory_sku_from_POST(): void
    {
        $post = [
            'rule' => [
                'name'          => 'Accessory SKU Save Rule',
                'replacement_sku' => 'REPL-ASKU-01',
                'is_active'     => '1',
                'sort_order'    => '0',
                'accessory_sku' => 'ACCESSORY-001',
            ],
        ];

        $controller = $this->makeControllerInstance($post);
        $controller->saveAction();

        $ruleId = (int) self::$write->fetchOne(
            'SELECT rule_id FROM ' . self::$ruleTable . ' WHERE name = ?',
            ['Accessory SKU Save Rule'],
        );
        $this->assertGreaterThan(0, $ruleId, 'Rule must be persisted');
        $this->ruleIdsToClean[] = $ruleId;

        $loaded = \Mage::getModel('uptactics_cartswap/rule')->load($ruleId);
        $this->assertSame('ACCESSORY-001', $loaded->getAccessorySku());
    }

    public function test_it_saveAction_persists_shipping_option_label_from_POST(): void
    {
        $post = [
            'rule' => [
                'name'                 => 'Shipping Label Save Rule',
                'replacement_sku'      => 'REPL-SHIPLBL-01',
                'is_active'            => '1',
                'sort_order'           => '0',
                'shipping_option_label' => 'Ship in 48 Hours',
            ],
        ];

        $controller = $this->makeControllerInstance($post);
        $controller->saveAction();

        $ruleId = (int) self::$write->fetchOne(
            'SELECT rule_id FROM ' . self::$ruleTable . ' WHERE name = ?',
            ['Shipping Label Save Rule'],
        );
        $this->assertGreaterThan(0, $ruleId, 'Rule must be persisted');
        $this->ruleIdsToClean[] = $ruleId;

        $loaded = \Mage::getModel('uptactics_cartswap/rule')->load($ruleId);
        $this->assertSame('Ship in 48 Hours', $loaded->getShippingOptionLabel());
    }

    public function test_it_saveAction_stores_NULL_when_shipping_option_label_POST_value_is_empty_string(): void
    {
        $post = [
            'rule' => [
                'name'                 => 'Shipping Label Empty String Rule',
                'replacement_sku'      => 'REPL-EMPTY-01',
                'is_active'            => '1',
                'sort_order'           => '0',
                'shipping_option_label' => '',
            ],
        ];

        $controller = $this->makeControllerInstance($post);
        $controller->saveAction();

        $ruleId = (int) self::$write->fetchOne(
            'SELECT rule_id FROM ' . self::$ruleTable . ' WHERE name = ?',
            ['Shipping Label Empty String Rule'],
        );
        $this->assertGreaterThan(0, $ruleId, 'Rule must be persisted');
        $this->ruleIdsToClean[] = $ruleId;

        $dbValue = self::$write->fetchOne(
            'SELECT shipping_option_label FROM ' . self::$ruleTable . ' WHERE rule_id = ?',
            [$ruleId],
        );
        $this->assertNull($dbValue, 'Empty-string POST must be stored as NULL');
    }

    public function test_it_does_not_expose_newConditionHtmlAction_as_a_public_method_on_the_controller(): void
    {
        $ref = new \ReflectionClass('Uptactics_CartSwap_Adminhtml_CartSwap_RuleController');
        $publicMethods = array_map(
            fn(\ReflectionMethod $m) => $m->getName(),
            $ref->getMethods(\ReflectionMethod::IS_PUBLIC),
        );
        $this->assertNotContains(
            'newConditionHtmlAction',
            $publicMethods,
            'newConditionHtmlAction must not be a public method on the controller',
        );
    }

    public function test_it_saveAction_allows_three_fields_in_the_whitelist_parent_sku_accessory_sku_and_shipping_option_label(): void
    {
        $controllerSource = file_get_contents(self::$controllerFile);
        $this->assertStringContainsString("'parent_sku'", $controllerSource, 'parent_sku must be in whitelist');
        $this->assertStringContainsString("'accessory_sku'", $controllerSource, 'accessory_sku must be in whitelist');
        $this->assertStringContainsString("'shipping_option_label'", $controllerSource, 'shipping_option_label must be in whitelist');
        $this->assertStringNotContainsString('newConditionHtmlAction', $controllerSource, 'newConditionHtmlAction must not exist');
        $this->assertStringNotContainsString("loadPost(['conditions'", $controllerSource, 'loadPost conditions block must not exist');
    }

    public function test_it_checks_ACL_resource_admin_catalog_uptactics_cartswap(): void
    {
        $ref = new \ReflectionClass('Uptactics_CartSwap_Adminhtml_CartSwap_RuleController');

        if ($ref->hasConstant('ADMIN_RESOURCE')) {
            $this->assertSame(
                'admin/catalog/uptactics_cartswap',
                $ref->getConstant('ADMIN_RESOURCE'),
            );
            return;
        }

        $method = $ref->getMethod('_isAllowed');
        $file = $method->getFileName();
        $start = $method->getStartLine();
        $end = $method->getEndLine();

        $lines = file($file);
        $body = implode('', array_slice($lines, $start - 1, $end - $start + 1));

        $this->assertStringContainsString('admin/catalog/uptactics_cartswap', $body);
    }
}
