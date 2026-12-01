<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\ComponentCollector;

use Yireo\ExtensionChecker\ComponentCollector\LayoutComponentCollector;

class LayoutComponentCollectorTest extends ComponentCollectorTestCase
{
    public function testFindsModuleNamesAsSoftRequirements()
    {
        $file = $this->createFile('default.xml', <<<XML
<page>
    <referenceBlock name="foo" template="Magento_Catalog::product/list.phtml"/>
    <block class="Magento\Framework\View\Element\Template" template="Vendor_Module2::foo.phtml"/>
</page>
XML);

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(
            ['Magento_Catalog' => false, 'Vendor_Module2' => false],
            $this->getHardRequirementsByName($components)
        );
        $this->assertSame([], $this->collectedClassNames, 'Layout files are not scanned for class names');
    }

    public function testFindsDefaultHyvaModalPattern()
    {
        $file = $this->createFile('default.xml', '<page><update handle="hyva_modal"/></page>');

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Hyva_Theme' => false], $this->getHardRequirementsByName($components));
    }

    public function testCustomPatterns()
    {
        $file = $this->createFile('default.xml', '<page><update handle="loki_components"/></page>');

        $components = $this->getCollector(['loki_components' => 'Loki_Components'])->getComponentsFromFile($file);

        $this->assertSame(['Loki_Components' => false], $this->getHardRequirementsByName($components));
    }

    public function testFileWithoutMatches()
    {
        $file = $this->createFile('default.xml', '<page><body/></page>');
        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    public function testIgnoresRemoveStatements()
    {
        $file = $this->createFile('default.xml', '<page><head><remove src="Vendor_Module::css/module.css"/></head></page>');

        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    public function testRemoveStatementDoesNotHideOtherReferences()
    {
        $file = $this->createFile('default.xml', <<<XML
<page>
    <head>
        <remove src="Vendor_Removed::css/module.css" />
    </head>
    <referenceBlock name="foo" template="Magento_Catalog::product/list.phtml"/>
</page>
XML);

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Magento_Catalog' => false], $this->getHardRequirementsByName($components));
    }

    public function testRemoveStatementDoesNotTriggerPatterns()
    {
        $file = $this->createFile('default.xml', '<page><head><remove src="Foo_Bar::css/hyva_modal.css"/></head></page>');

        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    private function getCollector(?array $patterns = null): LayoutComponentCollector
    {
        $arguments = [$this->getComponentFactory(), $this->getComponentCollector(), $this->getFileReadFactory()];
        if ($patterns !== null) {
            $arguments[] = $patterns;
        }

        return new LayoutComponentCollector(...$arguments);
    }
}
