<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\Component;

use Magento\Framework\App\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\ComponentCollector\LayoutComponentCollector;
use Yireo\ExtensionChecker\ComponentCollector\TemplateComponentCollector;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;

class ComponentFactoryCacheTest extends TestCase
{
    use TemporaryFolder;

    public function testSoftComponentFromLayoutBecomesHardWhenFoundInTemplate()
    {
        $folder = $this->createTemporaryFolder([
            'default.xml' => '<page><block template="Magento_Theme::foo.phtml"/></page>',
            'foo.phtml' => '<?= $block->getViewFileUrl(\'Magento_Theme::logo.svg\') ?>',
        ]);

        $objectManager = ObjectManager::getInstance();
        $componentFactory = $objectManager->create(ComponentFactory::class);
        $layoutCollector = $objectManager->create(LayoutComponentCollector::class, ['componentFactory' => $componentFactory]);
        $templateCollector = $objectManager->create(TemplateComponentCollector::class, ['componentFactory' => $componentFactory]);

        $layoutComponents = $layoutCollector->getComponentsFromFile($folder . '/default.xml');
        $templateComponents = $templateCollector->getComponentsFromFile($folder . '/foo.phtml');

        $this->assertFalse($layoutComponents[0]->isHardRequirement());
        $this->assertSame('Magento_Theme', $templateComponents[0]->getComponentName());
        $this->assertTrue($templateComponents[0]->isHardRequirement());
        $this->assertNotSame('', $templateComponents[0]->getPackageName());
        $this->assertTrue($componentFactory->createByModuleName('Magento_Theme')->isHardRequirement());
    }

    public function testFactoriesDoNotShareCache()
    {
        $objectManager = ObjectManager::getInstance();
        $objectManager->create(ComponentFactory::class)->createByModuleName('Magento_Theme', true);

        $component = $objectManager->create(ComponentFactory::class)->createByModuleName('Magento_Theme');
        $this->assertFalse($component->isHardRequirement());
    }
}
