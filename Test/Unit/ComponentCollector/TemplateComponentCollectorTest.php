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

    /**
     * @dataProvider getCommentedTemplateSnippets
     */
    #[DataProvider('getCommentedTemplateSnippets')]
    public function testIgnoresReferencesInComments(string $contents)
    {
        $file = $this->createFile('foo.phtml', $contents);

        $this->assertSame([], $this->getCollector()->getComponentsFromFile($file));
        $this->assertSame([], $this->collectedClassNames);
    }

    public static function getCommentedTemplateSnippets(): array
    {
        return [
            'HTML comment with module name' => ['<!-- Fix for compatibility with Magento_Wishlist::sth -->'],
            'HTML comment with class name' => ['<!-- Fix for Magento\Sales\Api\OrderRepositoryInterface -->'],
            'multi-line HTML comment' => ["<!--\n<?= \$block->getViewFileUrl('Magento_Theme::logo.svg') ?>\n-->"],
            'PHP slash comment' => ["<?php\n// Magento\Sales\Api\OrderRepositoryInterface\n"],
            'PHP hash comment' => ["<?php\n# Magento_Wishlist::sth\n"],
            'PHP block comment' => ["<?php\n/* Magento\Sales\Model\Order */\n"],
            'commented Hyva view model' => ["<?php\n// \$viewModels->require(Foo::class);\n"],
            'commented Hyva CSP helper' => ['<?php /* $hyvaCsp->registerInlineScript() */ ?>'],
        ];
    }

    public function testKeepsReferencesOutsideComments()
    {
        $file = $this->createFile('foo.phtml', <<<'PHTML'
<?php
/** @var \Magento\Catalog\Block\Product\View $block */
// Magento\Sales\Model\Order
?>
<!-- Magento_Wishlist::sth -->
<!-- ko template: 'Magento_Checkout/summary' --><!-- /ko -->
<img src="<?= $block->getViewFileUrl('Magento_Theme::logo.svg') // Magento_Cms::foo ?>"/>
PHTML);

        $components = $this->getCollector()->getComponentsFromFile($file);
        $hardRequirements = $this->getHardRequirementsByName($components);

        $this->assertArrayHasKey('Magento_Theme', $hardRequirements);
        $this->assertArrayNotHasKey('Magento_Wishlist', $hardRequirements);
        $this->assertArrayNotHasKey('Magento_Cms', $hardRequirements);
        $this->assertContains('\Magento\Catalog\Block\Product\View', $this->collectedClassNames);
        $this->assertNotContains('Magento\Sales\Model\Order', $this->collectedClassNames);
    }

    public function testUnclosedHtmlCommentIsScannedUnchanged()
    {
        $file = $this->createFile('foo.phtml', '<!-- unclosed <?= $block->getViewFileUrl(\'Magento_Theme::logo.svg\') ?>');

        $components = $this->getCollector()->getComponentsFromFile($file);

        $this->assertSame(['Magento_Theme' => true], $this->getHardRequirementsByName($components));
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
