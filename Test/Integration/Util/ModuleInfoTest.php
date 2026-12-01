<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\Util;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Module\ModuleList;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\Composer\ComposerFileProvider;
use Yireo\ExtensionChecker\Exception\ModuleNotFoundException;
use Yireo\ExtensionChecker\Test\Integration\Behaviour\InstalledCorePackage;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class ModuleInfoTest extends TestCase
{
    public function testIsKnown()
    {
        $moduleInfo = ObjectManager::getInstance()->get(ModuleInfo::class);
        $this->assertTrue($moduleInfo->isKnown('Magento_Catalog'));
        $this->assertFalse($moduleInfo->isKnown('Foo_Bar'));
    }

    public function testGetModuleFolder()
    {
        $moduleInfo = ObjectManager::getInstance()->get(ModuleInfo::class);
        $this->assertDirectoryExists($moduleInfo->getModuleFolder('Magento_Catalog'));

        $this->expectException(ModuleNotFoundException::class);
        $moduleInfo->getModuleFolder('Foo_Bar423432');
    }

    public function testGetModuleInfo()
    {
        $moduleInfo = ObjectManager::getInstance()->get(ModuleInfo::class);
        $this->assertNotEmpty($moduleInfo->getModuleInfo('Magento_Catalog'));

        $this->expectException(ModuleNotFoundException::class);
        $moduleInfo->getModuleFolder('Foo_Bar423432');
    }

    public function testGetModuleInfoOfDisabledModule()
    {
        $moduleInfo = $this->getModuleInfoWithDisabledModule('Magento_Cms');
        $info = $moduleInfo->getModuleInfo('Magento_Cms');

        $componentRegistrar = ObjectManager::getInstance()->get(ComponentRegistrar::class);
        $this->assertSame('Magento_Cms', $info['name']);
        $this->assertSame($componentRegistrar->getPath(ComponentRegistrar::MODULE, 'Magento_Cms'), $info['path']);
        $this->assertContains('Magento_Store', $info['sequence']);
        $this->assertDirectoryExists($moduleInfo->getModuleFolder('Magento_Cms'));
    }

    public function testComponentOfDisabledModuleHasPackageName()
    {
        $om = ObjectManager::getInstance();
        $composerFileProvider = $om->create(ComposerFileProvider::class, [
            'moduleInfo' => $this->getModuleInfoWithDisabledModule('Magento_Cms'),
        ]);
        $componentFactory = $om->create(ComponentFactory::class, [
            'composerFileProvider' => $composerFileProvider,
        ]);

        $component = $componentFactory->createByModuleName('Magento_Cms', true);
        $this->assertSame('Magento_Cms', $component->getComponentName());
        $this->assertSame(InstalledCorePackage::getName('module-cms'), $component->getPackageName());
    }

    private function getModuleInfoWithDisabledModule(string $disabledModuleName): ModuleInfo
    {
        $om = ObjectManager::getInstance();
        $realModuleList = $om->get(ModuleList::class);
        $moduleList = $this->createMock(ModuleList::class);
        $moduleList->method('getOne')->willReturnCallback(
            fn (string $moduleName) => $moduleName === $disabledModuleName ? null : $realModuleList->getOne($moduleName)
        );

        return $om->create(ModuleInfo::class, ['moduleList' => $moduleList]);
    }
}
