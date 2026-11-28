<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\Console\Command;

use InvalidArgumentException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\ComponentDetector\ComponentDetectorInterface;
use Yireo\ExtensionChecker\ComponentDetector\ComponentDetectorList;
use Yireo\ExtensionChecker\Console\Command\CreatePlantUmlDiagramCommand;
use Yireo\ExtensionChecker\Console\Command\InspectClassCommand;
use Yireo\ExtensionChecker\Console\Command\ListClassesCommand;
use Yireo\ExtensionChecker\Console\Command\ListDependenciesCommand;
use Yireo\ExtensionChecker\Message\Message;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\PhpClass\ClassInspector;
use Yireo\ExtensionChecker\PhpClass\ModuleCollector;
use Yireo\ExtensionChecker\Scan\Scan;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class ListCommandsTest extends TestCase
{
    public function testListDependenciesAsTable()
    {
        $commandTester = new CommandTester($this->getListDependenciesCommand('Foo_Bar'));

        $this->assertSame(0, $commandTester->execute(['--module' => 'Foo_Bar']));
        $display = $commandTester->getDisplay();
        $this->assertStringContainsString('Component name', $display);
        $this->assertMatchesRegularExpression('/Magento_Catalog\s+\|\s+module\s+\|\s+magento\/module-catalog\s+\|\s+104\.0\.0\s+\|\s+Yes\s+\|\s+No/', $display);
        $this->assertMatchesRegularExpression('/phpunit\/phpunit\s+\|\s+library\s+\|\s+phpunit\/phpunit\s+\|\s+10\.5\.0\s+\|\s+No\s+\|\s+Yes/', $display);
    }

    public function testListDependenciesAsJson()
    {
        $commandTester = new CommandTester($this->getListDependenciesCommand('Foo_Bar'));

        $this->assertSame(0, $commandTester->execute(['--module' => 'Foo_Bar', '--format' => 'json']));
        $data = json_decode($commandTester->getDisplay(), true);
        $this->assertSame(['Magento_Catalog', 'phpunit/phpunit'], array_column($data, 'component-name'));
        $this->assertSame([false, true], array_column($data, 'dev-requirement'));
    }

    public function testListDependenciesByPath()
    {
        $commandTester = new CommandTester($this->getListDependenciesCommand('Foo_Bar', 'app/code/Foo/Bar'));

        $this->assertSame(0, $commandTester->execute(['--path' => 'app/code/Foo/Bar', '--format' => 'json']));
        $this->assertCount(2, json_decode($commandTester->getDisplay(), true));
    }

    public function testListClassesAsTableAndJson()
    {
        $classNames = [Scan::class, ComponentDetectorInterface::class, 'Foo\Missing'];
        $command = new ListClassesCommand(new Json(), $this->getModuleCollector($classNames), $this->getModuleInfo());

        $commandTester = new CommandTester($command);
        $this->assertSame(0, $commandTester->execute(['--module' => 'Foo_Bar']));
        $display = $commandTester->getDisplay();
        $this->assertMatchesRegularExpression('/' . preg_quote(Scan::class, '/') . '\s+\|\s+class/', $display);
        $this->assertMatchesRegularExpression('/' . preg_quote(ComponentDetectorInterface::class, '/') . '\s+\|\s+interface/', $display);

        $this->assertSame(0, $commandTester->execute(['--module' => 'Foo_Bar', '--format' => 'json']));
        $this->assertSame($classNames, json_decode($commandTester->getDisplay(), true));
    }

    public function testListClassesByPath()
    {
        $command = new ListClassesCommand(
            new Json(),
            $this->getModuleCollector([Scan::class]),
            $this->getModuleInfo('app/code/Foo/Bar')
        );

        $commandTester = new CommandTester($command);
        $this->assertSame(0, $commandTester->execute(['--path' => 'app/code/Foo/Bar', '--format' => 'json']));
        $this->assertSame([Scan::class], json_decode($commandTester->getDisplay(), true));
    }

    public function testCreatePlantUmlDiagram()
    {
        $classInspector = $this->createMock(ClassInspector::class);
        $currentClass = '';
        $classInspector->method('setClassName')->willReturnCallback(
            function (string $className) use ($classInspector, &$currentClass) {
                $currentClass = $className;
                return $classInspector;
            }
        );
        $classInspector->method('getDependenciesFromConstructor')->willReturnCallback(
            function () use (&$currentClass) {
                return $currentClass === Message::class ? [MessageGroupLabels::class] : [];
            }
        );

        $command = new CreatePlantUmlDiagramCommand(
            $this->getModuleCollector([Message::class, ComponentDetectorInterface::class]),
            $classInspector,
            $this->getModuleInfo('app/code/Foo/Bar')
        );

        $commandTester = new CommandTester($command);
        $this->assertSame(0, $commandTester->execute(['--path' => 'app/code/Foo/Bar']));
        $lines = explode("\n", trim($commandTester->getDisplay(), " \f\n\r\t\v\x00"));

        $this->assertSame('@startuml', $lines[0]);
        $this->assertSame('@enduml', end($lines));
        $this->assertContains(
            'Yireo.ExtensionChecker.Message.Message *-- Yireo.ExtensionChecker.Message.MessageGroupLabels : constructor DI',
            $lines
        );
        $this->assertContains('Yireo.ExtensionChecker.Message.Message : getMessage()', $lines);
        $this->assertNotContains('Yireo.ExtensionChecker.Message.Message : __construct()', $lines);
        $this->assertContains(
            'Yireo.ExtensionChecker.ComponentDetector.ComponentDetectorInterface : getComponentsByModuleName()',
            $lines
        );
        $this->assertContains('interface Yireo.ExtensionChecker.ComponentDetector.ComponentDetectorInterface', $lines);
    }

    public function testInspectClassSkipsTestClasses()
    {
        $classInspector = $this->createMock(ClassInspector::class);
        $classInspector->method('setClassName')->with(Scan::class)->willReturnSelf();
        $classInspector->method('getDependencies')->willReturn([
            ModuleInfo::class,
            ObjectManagerInterface::class,
            'Yireo\ExtensionChecker\Test\Unit\Foo',
        ]);

        $commandTester = new CommandTester(new InspectClassCommand($classInspector));
        $this->assertSame(0, $commandTester->execute(['className' => Scan::class]));

        $display = $commandTester->getDisplay();
        $this->assertMatchesRegularExpression('/' . preg_quote(ModuleInfo::class, '/') . '\s+\|\s+class/', $display);
        $this->assertMatchesRegularExpression('/' . preg_quote(ObjectManagerInterface::class, '/') . '\s+\|\s+interface/', $display);
        $this->assertStringNotContainsString('\Test\\', $display);
    }

    public function testCommandsRequireModuleOrPath()
    {
        $commands = [
            $this->getListDependenciesCommand('Foo_Bar'),
            new ListClassesCommand(new Json(), $this->getModuleCollector([]), $this->getModuleInfo()),
            new CreatePlantUmlDiagramCommand(
                $this->getModuleCollector([]),
                $this->createMock(ClassInspector::class),
                $this->getModuleInfo()
            ),
        ];

        foreach ($commands as $command) {
            try {
                (new CommandTester($command))->execute([]);
                $this->fail('No exception thrown by ' . $command->getName());
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Either module name or module path is required', $exception->getMessage());
            }
        }
    }

    private function getListDependenciesCommand(string $moduleName, string $modulePath = ''): ListDependenciesCommand
    {
        $componentDetectorList = $this->createMock(ComponentDetectorList::class);
        $componentDetectorList->method('getComponentsByModuleName')->with($moduleName)->willReturn([
            new Component('Magento_Catalog', 'module', 'magento/module-catalog', '104.0.0', true),
            new Component('phpunit/phpunit', 'library', 'phpunit/phpunit', '10.5.0', false, true),
        ]);

        return new ListDependenciesCommand(new Json(), $componentDetectorList, $this->getModuleInfo($modulePath));
    }

    private function getModuleCollector(array $classNames): ModuleCollector
    {
        $moduleCollector = $this->createMock(ModuleCollector::class);
        $moduleCollector->method('getClassNamesFromModule')->with('Foo_Bar')->willReturn($classNames);

        return $moduleCollector;
    }

    private function getModuleInfo(string $modulePath = ''): ModuleInfo
    {
        $moduleInfo = $this->createMock(ModuleInfo::class);
        if ($modulePath === '') {
            $moduleInfo->expects($this->never())->method('getModuleNameFromPath');
            return $moduleInfo;
        }

        $moduleInfo->expects($this->once())->method('getModuleNameFromPath')->with($modulePath)->willReturn('Foo_Bar');
        return $moduleInfo;
    }
}
