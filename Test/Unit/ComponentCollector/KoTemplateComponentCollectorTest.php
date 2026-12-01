<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\ComponentCollector;

use Yireo\ExtensionChecker\ComponentCollector\KoTemplateComponentCollector;

class KoTemplateComponentCollectorTest extends ComponentCollectorTestCase
{
    public function testFindsModulesInTemplateReferences()
    {
        $file = $this->createFile('foo.html', <<<'HTML'
<!-- ko template: 'Magento_Checkout/summary/item/details' --><!-- /ko -->
<div data-bind="template: {name: 'Magento_Tax/checkout/shipping_method/price'}"></div>
<render args="'Magento_SalesRule/payment/discount'"></render>
<span data-bind="i18n: 'Hello world'"></span>
HTML);

        $this->assertSame(
            ['Magento_Checkout' => true, 'Magento_Tax' => true, 'Magento_SalesRule' => true],
            $this->getHardRequirementsByName($this->getCollector()->getComponentsFromFile($file))
        );
    }

    public function testFileWithoutMatches()
    {
        $file = $this->createFile('foo.html', '<!-- ko template: getTemplate() --><!-- /ko -->');
        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    private function getCollector(): KoTemplateComponentCollector
    {
        return new KoTemplateComponentCollector(
            $this->getFileReadFactory(),
            $this->getComponentCollector(),
            $this->getComponentFactory()
        );
    }
}
