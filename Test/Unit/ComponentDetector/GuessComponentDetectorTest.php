<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\ComponentDetector;

use Magento\Framework\Component\ComponentRegistrar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\ComponentDetector\GuessComponentDetector;
use Yireo\ExtensionChecker\Exception\ModuleNotFoundException;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class GuessComponentDetectorTest extends TestCase
{
    use TemporaryFolder;

    public function testAlwaysAddsFrameworkForEmptyModule()
    {
        $components = $this->getDetector($this->createTemporaryFolder(['registration.php' => '<?php']))
            ->getComponentsByModuleName('Foo_Bar');

        $this->assertSame(['magento/framework' => true], $this->getHardRequirementsByName($components));
        $this->assertSame(ComponentRegistrar::LIBRARY, $components[0]->getComponentType());
    }

    /**
     * @dataProvider getFolderStructures
     */
    #[DataProvider('getFolderStructures')]
    public function testGuessesComponentsFromFolderStructure(string $file, string $expectedModule, bool $expectedHard)
    {
        $folder = $this->createTemporaryFolder([$file => '']);

        $components = $this->getDetector($folder)->getComponentsByModuleName('Foo_Bar');

        $this->assertSame(
            ['magento/framework' => true, $expectedModule => $expectedHard],
            $this->getHardRequirementsByName($components)
        );
    }

    public static function getFolderStructures(): array
    {
        return [
            'Setup folder' => ['Setup/Patch/Data/Foo.php', 'Magento_Store', true],
            'Block folder' => ['Block/Foo.php', 'Magento_Store', true],
            'db_schema.xml' => ['etc/db_schema.xml', 'Magento_Store', true],
            'schema.graphqls' => ['etc/schema.graphqls', 'Magento_GraphQl', false],
            'graphql area' => ['etc/graphql/di.xml', 'Magento_GraphQl', false],
            'frontend area' => ['etc/frontend/routes.xml', 'Magento_Store', false],
            'adminhtml area' => ['etc/adminhtml/system.xml', 'Magento_Backend', false],
        ];
    }

    public function testUnknownModuleAddsExceptionMessage()
    {
        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->method('getModuleFolder')->willThrowException(new ModuleNotFoundException('Not found'));

        $messageBucket = $this->createMock(MessageBucket::class);
        $messageBucket->expects($this->once())->method('add')->with(
            'ModuleNotFoundException for module "Foo_Bar": Not found',
            MessageGroupLabels::GROUP_EXCEPTION
        );

        $detector = new GuessComponentDetector($this->getComponentFactory(), $moduleInfo, $messageBucket);
        $components = $detector->getComponentsByModuleName('Foo_Bar');

        $this->assertSame(['magento/framework' => true], $this->getHardRequirementsByName($components));
    }

    private function getDetector(string $moduleFolder): GuessComponentDetector
    {
        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->method('getModuleFolder')->with('Foo_Bar')->willReturn($moduleFolder);

        return new GuessComponentDetector(
            $this->getComponentFactory(),
            $moduleInfo,
            $this->createMock(MessageBucket::class)
        );
    }

    private function getComponentFactory(): ComponentFactory
    {
        $componentFactory = $this->createMock(ComponentFactory::class);
        $componentFactory->method('createByModuleName')->willReturnCallback(
            fn (string $moduleName, bool $hard = false) => new Component($moduleName, ComponentRegistrar::MODULE, '', '', $hard)
        );
        $componentFactory->method('createByLibraryName')->willReturnCallback(
            fn (string $name, ?string $version = null, bool $hard = false) => new Component(
                $name,
                ComponentRegistrar::LIBRARY,
                $name,
                '',
                $hard
            )
        );

        return $componentFactory;
    }

    private function getHardRequirementsByName(array $components): array
    {
        $result = [];
        foreach ($components as $component) {
            $result[$component->getComponentName()] = $component->isHardRequirement();
        }

        return $result;
    }
}
