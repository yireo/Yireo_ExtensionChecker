<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\XmlLayout;

use Magento\Framework\App\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\ComponentCollector\LayoutComponentCollector;
use Yireo\ExtensionChecker\ComponentDetector\LayoutComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\ModuleXmlComponentDetector;
use Yireo\ExtensionChecker\Message\Message;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Scan\ScanModuleXmlDependencies;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class LayoutRemoveStatementTest extends TestCase
{
    private string $folder = '';

    public function testRemoveStatementIsNotReportedAsDependency()
    {
        $this->folder = sys_get_temp_dir() . '/yireo-extensionchecker-' . uniqid('', true);
        mkdir($this->folder . '/view/frontend/layout', 0777, true);
        file_put_contents($this->folder . '/view/frontend/layout/default.xml', <<<XML
<page>
    <head>
        <remove src="Vendor_Removed::css/module.css"/>
    </head>
    <body>
        <referenceBlock name="foo" template="Magento_Catalog::product/list.phtml"/>
    </body>
</page>
XML);

        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->method('getModuleFolder')->willReturn($this->folder);

        $objectManager = ObjectManager::getInstance();
        $componentCollector = $objectManager->create(LayoutComponentCollector::class, [
            'componentFactory' => $objectManager->create(ComponentFactory::class),
        ]);
        $detector = $objectManager->create(LayoutComponentDetector::class, [
            'moduleInfo' => $moduleInfo,
            'componentCollector' => $componentCollector,
        ]);
        $components = $detector->getComponentsByModuleName('Vendor_Example');

        $componentNames = array_map(fn (Component $component) => $component->getComponentName(), $components);
        $this->assertContains('Magento_Catalog', $componentNames);
        $this->assertNotContains('Vendor_Removed', $componentNames);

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

        $this->assertNotContains('Module "Vendor_Removed" has no module.xml entry', $messages);
        $this->assertNotContains(
            'Module "Magento_Catalog" has no module.xml entry',
            $messages,
            'Template references in layout XML are soft requirements'
        );
    }

    protected function tearDown(): void
    {
        if ($this->folder !== '') {
            unlink($this->folder . '/view/frontend/layout/default.xml');
            rmdir($this->folder . '/view/frontend/layout');
            rmdir($this->folder . '/view/frontend');
            rmdir($this->folder . '/view');
            rmdir($this->folder);
        }

        parent::tearDown();
    }
}
