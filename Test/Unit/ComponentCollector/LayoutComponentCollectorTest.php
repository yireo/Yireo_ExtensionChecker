<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\ComponentCollector;

use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @dataProvider getHyvaLayoutSnippets
     */
    #[DataProvider('getHyvaLayoutSnippets')]
    public function testFindsHyvaHandlesAsSoftRequirements(string $contents)
    {
        $file = $this->createFile('default.xml', $contents);

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Hyva_Theme' => false], $this->getHardRequirementsByName($components));
    }

    public static function getHyvaLayoutSnippets(): array
    {
        return [
            'issue 31 snippet' => ['<page><update handle="hyva_modal"/></page>'],
            'form validation' => ['<page><update handle="hyva_form_validation"/></page>'],
            'single quotes' => ["<page><update handle='hyva_default'/></page>"],
            'multiple handles' => ['<page><update handle="hyva_modal"/><update handle="hyva_form_validation"/></page>'],
        ];
    }

    /**
     * @dataProvider getNonHyvaLayoutSnippets
     */
    #[DataProvider('getNonHyvaLayoutSnippets')]
    public function testIgnoresNonHyvaHandles(string $contents)
    {
        $file = $this->createFile('default.xml', $contents);
        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    public static function getNonHyvaLayoutSnippets(): array
    {
        return [
            'regular handle' => ['<page><update handle="customer_account"/></page>'],
            'prefixed handle' => ['<page><update handle="nothyva_modal"/></page>'],
            'block name' => ['<page><referenceBlock name="hyva_modal"/></page>'],
            'removed hyva handle' => ['<page><remove handle="hyva_modal"/></page>'],
        ];
    }

    public function testFindsHyvaLayoutFileName()
    {
        $file = $this->createFile('hyva_catalog_product_view.xml', '<page><body/></page>');

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Hyva_Theme' => false], $this->getHardRequirementsByName($components));
    }

    public function testIgnoresNonHyvaLayoutFileName()
    {
        $file = $this->createFile('catalog_product_view_hyva_.xml', '<page><body/></page>');
        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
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

    public function testIgnoresCommentedOutReferences()
    {
        $file = $this->createFile('default.xml', <<<XML
<page>
    <!-- <referenceBlock name="foo" template="Magento_Wishlist::sth.phtml"/> -->
    <!--
        <update handle="hyva_modal"/>
    -->
    <referenceBlock name="bar" template="Magento_Catalog::product/list.phtml"/>
</page>
XML);

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Magento_Catalog' => false], $this->getHardRequirementsByName($components));
    }

    public function testIgnoresRemoveStatementsInsideComments()
    {
        $file = $this->createFile('default.xml', <<<XML
<page>
    <!-- <remove src="Vendor_Removed::css/module.css"/> -->
    <head><remove src="Vendor_Other::css/module.css"/></head>
    <referenceBlock name="foo" template="Magento_Catalog::product/list.phtml"/>
</page>
XML);

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Magento_Catalog' => false], $this->getHardRequirementsByName($components));
    }

    public function testUnclosedCommentKeepsReferences()
    {
        $file = $this->createFile(
            'default.xml',
            '<page><!-- unclosed <referenceBlock name="foo" template="Magento_Catalog::list.phtml"/></page>'
        );

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Magento_Catalog' => false], $this->getHardRequirementsByName($components));
    }

    public function testHyvaLayoutFileNameIsDetectedDespiteComments()
    {
        $file = $this->createFile('hyva_default.xml', '<page><!-- Magento_Wishlist::sth --></page>');

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Hyva_Theme' => false], $this->getHardRequirementsByName($components));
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
