<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\XmlLayout;

use Magento\Framework\App\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\ComponentDetector\LayoutComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\ModuleXmlComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\XmlComponentDetector;
use Yireo\ExtensionChecker\Message\Message;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Scan\ScanModuleXmlDependencies;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class XmlCommentsTest extends TestCase
{
    use TemporaryFolder;

    public function testCommentedReferencesAreNotReportedAsDependencies()
    {
        $folder = $this->createTemporaryFolder([
            'etc/di.xml' => <<<XML
<config>
    <!--
    <preference for="Magento\Sales\Api\OrderRepositoryInterface" type="Vendor\Example\Model\OrderRepository"/>
    <type name="Magento_Wishlist::foo"/>
    -->
    <type name="Magento\Catalog\Api\ProductRepositoryInterface"/>
</config>
XML,
            'view/frontend/layout/default.xml' => <<<XML
<page>
    <!-- <referenceBlock name="foo" template="Magento_Wishlist::sth.phtml"/> -->
    <!-- <update handle="hyva_modal"/> -->
    <referenceBlock name="bar" template="Magento_Cms::foo.phtml"/>
</page>
XML,
        ]);

        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->method('getModuleFolder')->willReturn($folder);

        $objectManager = ObjectManager::getInstance();
        $components = array_merge(
            $objectManager->create(XmlComponentDetector::class, ['moduleInfo' => $moduleInfo])
                ->getComponentsByModuleName('Vendor_Example'),
            $objectManager->create(LayoutComponentDetector::class, ['moduleInfo' => $moduleInfo])
                ->getComponentsByModuleName('Vendor_Example')
        );

        $componentNames = array_map(fn (Component $component) => $component->getComponentName(), $components);
        $this->assertContains('Magento_Catalog', $componentNames);
        $this->assertContains('Magento_Cms', $componentNames);
        $this->assertNotContains('Magento_Sales', $componentNames);
        $this->assertNotContains('Magento_Wishlist', $componentNames);
        $this->assertNotContains('Hyva_Theme', $componentNames);

        $moduleXmlComponentDetector = $this->createMock(ModuleXmlComponentDetector::class);
        $moduleXmlComponentDetector->method('getComponentsByModuleName')->willReturn([]);

        $messageBucket = $objectManager->get(MessageBucket::class);
        $messageBucket->clean();

        $scan = $objectManager->create(ScanModuleXmlDependencies::class, [
            'moduleXmlComponentDetector' => $moduleXmlComponentDetector,
        ]);
        $scan->scan('Vendor_Example', $components);

        $messages = array_map(fn (Message $message) => $message->getMessage(), $messageBucket->getMessages());
        $messageBucket->clean();

        $this->assertContains('Module "Magento_Catalog" has no module.xml entry', $messages);
        $this->assertNotContains('Module "Magento_Sales" has no module.xml entry', $messages);
        $this->assertNotContains('Module "Magento_Wishlist" has no module.xml entry', $messages);
    }
}
