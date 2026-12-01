<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\ComponentCollector;

use Yireo\ExtensionChecker\ComponentCollector\JsComponentCollector;

class JsComponentCollectorTest extends ComponentCollectorTestCase
{
    public function testFindsModulesInDefineAsHardRequirements()
    {
        $file = $this->createFile('foo.js', <<<'JS'
define([
    'jquery',
    'mage/url',
    'Magento_Checkout/js/model/quote',
    "Magento_Customer/js/customer-data"
], function ($, url, quote, customerData) {
    'use strict';
    var other = require('Magento_Catalog/js/price-utils');
});
JS);

        $this->assertSame(
            ['Magento_Checkout' => true, 'Magento_Customer' => true, 'Magento_Catalog' => true],
            $this->getHardRequirementsByName($this->getCollector()->getComponentsFromFile($file))
        );
    }

    public function testIgnoresCommentsButKeepsUrls()
    {
        $file = $this->createFile('foo.js', <<<'JS'
/* 'Magento_Sales/js/foo' */
// 'Magento_Wishlist/js/foo'
define(['Magento_Checkout/js/model/quote'], function () {
    var urls = ['https://example.com', '//cdn.example.com', 'Magento_Store/js/foo']; // 'Magento_Review/js/foo'
    /**
     * 'Magento_Bundle/js/foo'
     */
});
JS);

        $this->assertSame(
            ['Magento_Checkout' => true, 'Magento_Store' => true],
            $this->getHardRequirementsByName($this->getCollector()->getComponentsFromFile($file))
        );
    }

    public function testRequireJsConfigOnlyLeadsToSoftRequirements()
    {
        $file = $this->createFile('requirejs-config.js', <<<'JS'
var config = {
    config: {
        mixins: {
            'Magento_Checkout/js/action/place-order': {'Foo_Bar/js/place-order-mixin': true}
        }
    },
    map: {'*': {uiFoo: 'uiComponent'}}
};
JS);

        $this->assertSame(
            ['Magento_Checkout' => false, 'Foo_Bar' => false, 'Magento_Ui' => false],
            $this->getHardRequirementsByName($this->getCollector()->getComponentsFromFile($file))
        );
    }

    public function testMapsAliasesToModules()
    {
        $file = $this->createFile('foo.js', "define(['uiComponent', 'uiRegistry'], function (Component, registry) {});");

        $this->assertSame(
            ['Magento_Ui' => true],
            $this->getHardRequirementsByName($this->getCollector()->getComponentsFromFile($file))
        );
    }

    public function testIgnoresAliasesWithoutQuotesAndLibraryIds()
    {
        $file = $this->createFile('foo.js', "define(['jquery', 'ko', 'underscore', 'mage/translate'], function () { var uiComponent = 1; });");

        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    public function testIgnoresAliasesInComments()
    {
        $file = $this->createFile('foo.js', <<<'JS'
/* define(['uiComponent'], function () {}); */
// require(['uiRegistry']);
define(['jquery'], function ($) {});
JS);

        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    private function getCollector(): JsComponentCollector
    {
        return new JsComponentCollector(
            $this->getFileReadFactory(),
            $this->getComponentCollector(),
            $this->getComponentFactory(),
            ['uiComponent' => 'Magento_Ui', 'uiRegistry' => 'Magento_Ui']
        );
    }
}
