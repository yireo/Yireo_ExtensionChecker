<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\XmlLayout;

use Magento\Framework\App\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\ComponentDetector\JsComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\TemplateComponentDetector;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class TemplateCommentsTest extends TestCase
{
    use TemporaryFolder;

    protected function tearDown(): void
    {
        ObjectManager::getInstance()->get(MessageBucket::class)->clean();
        parent::tearDown();
    }

    public function testCommentedReferencesInTemplatesAreNotReportedAsDependencies()
    {
        $folder = $this->createTemporaryFolder([
            'view/frontend/templates/example.phtml' => <<<'PHTML'
<?php
// Fix for compatibility with Magento\Sales\Api\OrderRepositoryInterface
/* $viewModels->require(Foo::class); */
?>
<!-- <?= $block->getViewFileUrl('Magento_Wishlist::sth.png') ?> -->
<img src="<?= $block->getViewFileUrl('Magento_Cms::logo.svg') ?>"/>
PHTML,
            'view/frontend/web/template/example.html' => <<<'HTML'
<!-- Fix for compatibility with 'Magento_Review/template' -->
<!-- ko template: 'Magento_Checkout/summary/item/details' --><!-- /ko -->
HTML,
            'view/frontend/web/js/example.js' => <<<'JS'
// define(['Magento_Newsletter/js/foo'], function () {});
define(['Magento_Customer/js/customer-data'], function () {});
JS,
        ]);

        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->method('getModuleFolder')->willReturn($folder);

        $objectManager = ObjectManager::getInstance();
        $components = array_merge(
            $objectManager->create(TemplateComponentDetector::class, ['moduleInfo' => $moduleInfo])
                ->getComponentsByModuleName('Vendor_Example'),
            $objectManager->create(JsComponentDetector::class, ['moduleInfo' => $moduleInfo])
                ->getComponentsByModuleName('Vendor_Example')
        );

        $componentNames = array_map(fn (Component $component) => $component->getComponentName(), $components);
        $this->assertContains('Magento_Cms', $componentNames);
        $this->assertContains('Magento_Checkout', $componentNames);
        $this->assertContains('Magento_Customer', $componentNames);
        $this->assertNotContains('Magento_Sales', $componentNames);
        $this->assertNotContains('Magento_Wishlist', $componentNames);
        $this->assertNotContains('Magento_Review', $componentNames);
        $this->assertNotContains('Magento_Newsletter', $componentNames);
        $this->assertNotContains('Hyva_Theme', $componentNames);
    }
}
