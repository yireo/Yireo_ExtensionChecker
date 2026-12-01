<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\ComponentCollector;

use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @dataProvider getHyvaTemplateSnippets
     */
    #[DataProvider('getHyvaTemplateSnippets')]
    public function testFindsHyvaPatternsAsSoftRequirements(string $contents)
    {
        $file = $this->createFile('hyva.phtml', $contents);

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Hyva_Theme' => false], $this->getHardRequirementsByName($components));
    }

    public static function getHyvaTemplateSnippets(): array
    {
        return [
            'issue 31 snippet' => ['<div x-data="{...hyva.modal(), foo: true}"></div>'],
            'window prefix' => ['<script>window.hyva.formValidation(form);</script>'],
            'whitespace before call' => ['<script>hyva.getFormKey ()</script>'],
            'view model registry' => ['<?php $heroicons = $viewModels->require(Foo::class);'],
            'CSP helper' => ['<?php $hyvaCsp->registerInlineScript() ?>'],
            'multiple patterns' => ['<?php $hyvaCsp->registerInlineScript() ?><div x-data="hyva.modal()"></div>'],
        ];
    }

    /**
     * @dataProvider getNonHyvaTemplateSnippets
     */
    #[DataProvider('getNonHyvaTemplateSnippets')]
    public function testIgnoresTextThatOnlyLooksLikeHyva(string $contents)
    {
        $file = $this->createFile('foo.phtml', $contents);
        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    public static function getNonHyvaTemplateSnippets(): array
    {
        return [
            'documentation URL' => ['<!-- See https://docs.hyva.io/hyva-themes/ for details -->'],
            'property access' => ['<script>if (window.hyva.str) {}</script>'],
            'other prefix' => ['<script>nothyva.modal()</script>'],
            'uppercase method' => ['<script>hyva.Modal()</script>'],
        ];
    }

    public function testCustomPatterns()
    {
        $file = $this->createFile('foo.phtml', '<div x-data="loki.component()"></div>');

        $components = $this->getCollector(['/\bloki\.component\(/' => 'Loki_Components'])->getComponentsFromFile($file);

        $this->assertSame(['Loki_Components' => false], $this->getHardRequirementsByName($components));
    }

    public function testFileWithoutMatches()
    {
        $file = $this->createFile('foo.phtml', '<div>hello world</div>');
        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
    }

    private function getCollector(?array $patterns = null): TemplateComponentCollector
    {
        $arguments = [$this->getFileReadFactory(), $this->getComponentCollector(), $this->getComponentFactory()];
        if ($patterns !== null) {
            $arguments[] = $patterns;
        }

        return new TemplateComponentCollector(...$arguments);
    }
}
