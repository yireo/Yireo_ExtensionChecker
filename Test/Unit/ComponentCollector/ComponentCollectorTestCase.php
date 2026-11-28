<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\ComponentCollector;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Filesystem\File\ReadFactory as FileReadFactory;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\PhpClass\ComponentCollector;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;

abstract class ComponentCollectorTestCase extends TestCase
{
    use TemporaryFolder;

    protected array $collectedClassNames = [];

    protected function getFileReadFactory(): FileReadFactory
    {
        return new FileReadFactory(new DriverPool());
    }

    protected function getComponentFactory(): ComponentFactory
    {
        $componentFactory = $this->createMock(ComponentFactory::class);
        $componentFactory->method('createByModuleName')->willReturnCallback(
            fn (string $moduleName, bool $hardRequirement = false) => new Component(
                $moduleName,
                ComponentRegistrar::MODULE,
                '',
                '',
                $hardRequirement
            )
        );

        return $componentFactory;
    }

    protected function getComponentCollector(): ComponentCollector
    {
        $componentCollector = $this->createMock(ComponentCollector::class);
        $componentCollector->method('getComponentsByClasses')->willReturnCallback(
            function (array $classNames) {
                $this->collectedClassNames = array_merge($this->collectedClassNames, $classNames);
                return array_map(
                    fn (string $className) => new Component('class:' . $className, ComponentRegistrar::MODULE, '', '', true),
                    $classNames
                );
            }
        );

        return $componentCollector;
    }

    protected function createFile(string $fileName, string $contents): string
    {
        return $this->createTemporaryFolder([$fileName => $contents]) . '/' . $fileName;
    }

    /**
     * @param Component[] $components
     * @return array<string, bool>
     */
    protected function getHardRequirementsByName(array $components): array
    {
        $result = [];
        foreach ($components as $component) {
            $result[$component->getComponentName()] = $component->isHardRequirement();
        }

        return $result;
    }
}
