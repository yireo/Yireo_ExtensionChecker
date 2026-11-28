<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\ComponentCollector;

use Yireo\ExtensionChecker\ComponentCollector\XmlComponentCollector;

class XmlComponentCollectorTest extends ComponentCollectorTestCase
{
    public function testFindsClassNamesInDiXml()
    {
        $file = $this->createFile('di.xml', <<<XML
<config>
    <type name="Magento\Catalog\Model\Product">
        <plugin name="foo" type="Vendor\Module\Plugin\AddFoo"/>
    </type>
    <preference for="Magento\Customer\Api\CustomerRepositoryInterface" type="Vendor\Module\Model\CustomerRepository"/>
</config>
XML);

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertContains('Magento\Catalog\Model\Product', $this->collectedClassNames);
        $this->assertContains('Magento\Customer\Api\CustomerRepositoryInterface', $this->collectedClassNames);
        $this->assertContains('Vendor\Module\Plugin\AddFoo', $this->collectedClassNames);
        $this->assertCount(count($this->collectedClassNames), $components);
    }

    public function testFindsModuleNamesAsHardRequirements()
    {
        $file = $this->createFile('acl.xml', '<config><resource id="Magento_Backend::admin"/></config>');

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Magento_Backend' => true], $this->getHardRequirementsByName($components));
    }

    public function testFindsHyvaPatterns()
    {
        $file = $this->createFile('di.xml', '<config><argument name="x">hyva.modal</argument></config>');

        $this->assertSame(
            ['Hyva_Theme' => true],
            $this->getHardRequirementsByName($this->getCollector()->getComponentsFromFile($file))
        );
    }

    public function testFileWithoutMatches()
    {
        $file = $this->createFile('config.xml', '<config><default><foo>bar</foo></default></config>');
        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    private function getCollector(): XmlComponentCollector
    {
        return new XmlComponentCollector(
            $this->getFileReadFactory(),
            $this->getComponentFactory(),
            $this->getComponentCollector()
        );
    }
}
