<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\Component;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\Composer\ComposerFile;
use Yireo\ExtensionChecker\Composer\ComposerFileProvider;
use Yireo\ExtensionChecker\Composer\ComposerProvider;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Exception\ModuleNotFoundException;
use Yireo\ExtensionChecker\Message\MessageBucket;

class ComponentFactoryTest extends TestCase
{
    private int $composerLookups = 0;

    public function testCreateByModuleName()
    {
        $component = $this->getComponentFactory()->createByModuleName('Foo_Bar', true);

        $this->assertSame('Foo_Bar', $component->getComponentName());
        $this->assertSame(ComponentRegistrar::MODULE, $component->getComponentType());
        $this->assertSame('foo/bar', $component->getPackageName());
        $this->assertSame('1.2.3', $component->getPackageVersion());
        $this->assertTrue($component->isHardRequirement());
    }

    public function testCachesComponentPerModuleName()
    {
        $componentFactory = $this->getComponentFactory();
        $first = $componentFactory->createByModuleName('Foo_Bar');
        $second = $componentFactory->createByModuleName('Foo_Bar');

        $this->assertSame($first, $second);
        $this->assertSame(1, $this->composerLookups);
    }

    public function testSoftComponentIsUpgradedToHardRequirement()
    {
        $componentFactory = $this->getComponentFactory();
        $soft = $componentFactory->createByModuleName('Foo_Bar');
        $hard = $componentFactory->createByModuleName('Foo_Bar', true);

        $this->assertFalse($soft->isHardRequirement());
        $this->assertTrue($hard->isHardRequirement());
        $this->assertSame('foo/bar', $hard->getPackageName());
        $this->assertSame('1.2.3', $hard->getPackageVersion());
        $this->assertSame(1, $this->composerLookups);
    }

    public function testHardComponentStaysHardRequirement()
    {
        $componentFactory = $this->getComponentFactory();
        $hard = $componentFactory->createByModuleName('Foo_Bar', true);

        $this->assertSame($hard, $componentFactory->createByModuleName('Foo_Bar'));
        $this->assertTrue($componentFactory->createByModuleName('Foo_Bar')->isHardRequirement());
    }

    public function testCacheIsNotSharedBetweenFactories()
    {
        $this->getComponentFactory()->createByModuleName('Foo_Bar', true);
        $component = $this->getComponentFactory()->createByModuleName('Foo_Bar');

        $this->assertFalse($component->isHardRequirement());
    }

    public function testUnknownModuleGetsEmptyPackageName()
    {
        $component = $this->getComponentFactory()->createByModuleName('Unknown_Module', true);
        $this->assertSame('Unknown_Module', $component->getComponentName());
        $this->assertSame('', $component->getPackageName());
        $this->assertSame('', $component->getPackageVersion());
        $this->assertTrue($component->isHardRequirement());
    }

    public function testUninstalledModuleGetsKnownPackageName()
    {
        $componentFactory = $this->getComponentFactory(['Hyva_Theme' => 'hyva-themes/magento2-theme-module']);

        $this->assertSame(
            'hyva-themes/magento2-theme-module',
            $componentFactory->createByModuleName('Hyva_Theme', true)->getPackageName()
        );
        $this->assertSame('', $componentFactory->createByModuleName('Unknown_Module')->getPackageName());
    }

    public function testInstalledModuleKeepsComposerPackageName()
    {
        $componentFactory = $this->getComponentFactory(['Foo_Bar' => 'foo/other']);
        $this->assertSame('foo/bar', $componentFactory->createByModuleName('Foo_Bar')->getPackageName());
    }

    public function testMagentoFrameworkModuleDoesNotThrow()
    {
        $component = $this->getComponentFactory()->createByModuleName('Magento_Framework');
        $this->assertSame('Magento_Framework', $component->getComponentName());
        $this->assertSame('', $component->getPackageName());
    }

    public function testModuleWithoutComposerNameGetsEmptyPackageName()
    {
        $component = $this->getComponentFactory()->createByModuleName('Foo_NoName');
        $this->assertSame('', $component->getPackageName());
    }

    public function testCreateByLibraryName()
    {
        $componentFactory = $this->getComponentFactory();
        $component = $componentFactory->createByLibraryName('foo/library', null, true);

        $this->assertSame('foo/library', $component->getComponentName());
        $this->assertSame(ComponentRegistrar::LIBRARY, $component->getComponentType());
        $this->assertSame('foo/library', $component->getPackageName());
        $this->assertSame('4.5.6', $component->getPackageVersion());
        $this->assertTrue($component->isHardRequirement());

        $this->assertSame('7.0.0', $componentFactory->createByLibraryName('foo/library', '7.0.0')->getPackageVersion());
    }

    private function getComponentFactory(array $knownPackageNames = []): ComponentFactory
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturnCallback(
            fn (string $className, array $arguments) => new Component(
                $arguments['componentName'],
                $arguments['componentType'],
                $arguments['packageName'],
                $arguments['packageVersion'],
                $arguments['hardRequirement']
            )
        );

        $composerFileProvider = $this->createMock(ComposerFileProvider::class);
        $composerFileProvider->method('getComposerFileByModuleName')->willReturnCallback(
            function (string $moduleName) {
                $this->composerLookups++;
                if ($moduleName === 'Foo_NoName') {
                    $composerFile = $this->createMock(ComposerFile::class);
                    $composerFile->method('getName')->willThrowException(new RuntimeException('No "name"'));
                    return $composerFile;
                }

                if ($moduleName !== 'Foo_Bar') {
                    throw new ModuleNotFoundException('Module "' . $moduleName . '" not found');
                }

                $composerFile = $this->createMock(ComposerFile::class);
                $composerFile->method('getName')->willReturn('foo/bar');
                return $composerFile;
            }
        );

        $composerProvider = $this->createMock(ComposerProvider::class);
        $composerProvider->method('getVersionByComposerName')->willReturnMap([
            ['foo/bar', '1.2.3'],
            ['foo/library', '4.5.6'],
            ['hyva-themes/magento2-theme-module', ''],
            ['', ''],
        ]);

        return new ComponentFactory(
            $objectManager,
            $composerFileProvider,
            $composerProvider,
            $this->createMock(MessageBucket::class),
            new RuntimeConfig(),
            $knownPackageNames
        );
    }
}
