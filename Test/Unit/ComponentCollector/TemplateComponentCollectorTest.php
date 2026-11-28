<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\ComponentCollector;

use Yireo\ExtensionChecker\ComponentCollector\TemplateComponentCollector;

class TemplateComponentCollectorTest extends ComponentCollectorTestCase
{
    public function testFindsModuleNamesAsHardRequirements()
    {
        $file = $this->createFile('foo.phtml', '<?= $block->getChildHtml() ?><img src="<?= $block->getViewFileUrl(\'Magento_Theme::logo.svg\') ?>"/>');

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Magento_Theme' => true], $this->getHardRequirementsByName($components));
    }

    public function testPassesClassNamesIncludingFactoryOriginToComponentCollector()
    {
        $file = $this->createFile('foo.phtml', <<<'PHTML'
<?php
/** @var \Magento\Catalog\Block\Product\View $block */
/** @var Magento\Catalog\Model\ProductFactory $productFactory */
/** @var Escaper $escaper */
PHTML);

        $this->getCollector()->getComponentsFromFile($file);

        $this->assertContains('\Magento\Catalog\Block\Product\View', $this->collectedClassNames);
        $this->assertContains('Magento\Catalog\Model\ProductFactory', $this->collectedClassNames);
        $this->assertContains('Magento\Catalog\Model\Product', $this->collectedClassNames);
        $this->assertNotContains('Escaper', $this->collectedClassNames);
    }

    public function testFindsHyvaPatterns()
    {
        $modalFile = $this->createFile('modal.phtml', '<div x-data="hyva.modal()"></div>');
        $viewModelFile = $this->createFile('viewmodel.phtml', '<?php $heroicons = $viewModels->require(Foo::class);');

        $this->assertSame(
            ['Hyva_Theme' => true],
            $this->getHardRequirementsByName($this->getCollector()->getComponentsFromFile($modalFile))
        );
        $this->assertSame(
            ['Hyva_Theme' => true],
            $this->getHardRequirementsByName($this->getCollector()->getComponentsFromFile($viewModelFile))
        );
    }

    public function testFileWithoutMatches()
    {
        $file = $this->createFile('foo.phtml', '<div>hello world</div>');
        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    private function getCollector(): TemplateComponentCollector
    {
        return new TemplateComponentCollector(
            $this->getFileReadFactory(),
            $this->getComponentCollector(),
            $this->getComponentFactory()
        );
    }
}
