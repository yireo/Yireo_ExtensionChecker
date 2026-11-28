<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\Console\Command;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Console\CommandList;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ExtensionChecker\Console\Command\CreatePlantUmlDiagramCommand;
use Yireo\ExtensionChecker\Console\Command\InspectClassCommand;
use Yireo\ExtensionChecker\Console\Command\ListClassesCommand;
use Yireo\ExtensionChecker\Console\Command\ListDependenciesCommand;
use Yireo\ExtensionChecker\Console\Command\ListModulesCommand;
use Yireo\ExtensionChecker\Console\Command\ScanCommand;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Scan\Scan;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class CommandListTest extends TestCase
{
    protected function tearDown(): void
    {
        ObjectManager::getInstance()->get(MessageBucket::class)->clean();
        parent::tearDown();
    }

    public function testAllCommandsAreRegistered()
    {
        $commands = ObjectManager::getInstance()->get(CommandList::class)->getCommands();
        $names = [];
        foreach ($commands as $command) {
            if (str_starts_with((string)$command->getName(), 'yireo_extensionchecker:')) {
                $names[] = $command->getName();
            }
        }

        sort($names);
        $this->assertSame([
            'yireo_extensionchecker:autofix:composer-json',
            'yireo_extensionchecker:autofix:module-xml',
            'yireo_extensionchecker:check-magento-version',
            'yireo_extensionchecker:create-plantuml-diagram',
            'yireo_extensionchecker:diff:composer-json',
            'yireo_extensionchecker:diff:module-xml',
            'yireo_extensionchecker:inspect-class',
            'yireo_extensionchecker:list-classes',
            'yireo_extensionchecker:list-dependencies',
            'yireo_extensionchecker:list:modules',
            'yireo_extensionchecker:scan',
            'yireo_extensionchecker:suggest:composer-json',
            'yireo_extensionchecker:suggest:module-xml',
        ], $names);
    }

    public function testScanCommandUsesProxy()
    {
        $command = ObjectManager::getInstance()->create(ScanCommand::class);
        $scan = (new ReflectionProperty(ScanCommand::class, 'scan'))->getValue($command);

        $this->assertInstanceOf(Scan\Proxy::class, $scan);
    }

    public function testListDependenciesByPath()
    {
        $commandTester = new CommandTester($this->getCommand(ListDependenciesCommand::class));

        $this->assertSame(0, $commandTester->execute(['--path' => $this->getModulePath(), '--format' => 'json']));
        $data = json_decode($commandTester->getDisplay(), true);
        $names = array_column($data, 'component-name');
        $this->assertContains('Magento_Catalog', $names);
        $this->assertNotContains('Yireo_ExtensionChecker', $names);
    }

    public function testListClassesByPathEqualsByModule()
    {
        $commandTester = new CommandTester($this->getCommand(ListClassesCommand::class));

        $this->assertSame(0, $commandTester->execute(['--module' => 'Yireo_ExtensionChecker', '--format' => 'json']));
        $byModule = json_decode($commandTester->getDisplay(), true);
        $this->assertContains(ModuleInfo::class, $byModule);

        $this->assertSame(0, $commandTester->execute(['--path' => $this->getModulePath(), '--format' => 'json']));
        $this->assertSame($byModule, json_decode($commandTester->getDisplay(), true));
    }

    public function testCreatePlantUmlDiagram()
    {
        $commandTester = new CommandTester($this->getCommand(CreatePlantUmlDiagramCommand::class));

        $this->assertSame(0, $commandTester->execute(['--module' => 'Yireo_ExtensionChecker']));
        $display = $commandTester->getDisplay();
        $this->assertStringStartsWith('@startuml', $display);
        $this->assertStringContainsString('@enduml', $display);
        $this->assertStringContainsString(
            'Yireo.ExtensionChecker.Scan.Scan *-- Yireo.ExtensionChecker.Util.ModuleInfo : constructor DI',
            $display
        );
        $this->assertStringContainsString('interface Yireo.ExtensionChecker.Suggestion.SuggestionInterface', $display);
    }

    public function testInspectClass()
    {
        $commandTester = new CommandTester($this->getCommand(InspectClassCommand::class));

        $this->assertSame(0, $commandTester->execute(['className' => Scan::class]));
        $this->assertMatchesRegularExpression(
            '/' . preg_quote(ModuleInfo::class, '/') . '\s+\|\s+class/',
            $commandTester->getDisplay()
        );
    }

    public function testListModulesShowsThisModuleAsEnabled()
    {
        $commandTester = new CommandTester($this->getCommand(ListModulesCommand::class));

        $this->assertSame(0, $commandTester->execute(['--format' => 'json']));
        $rows = [];
        foreach (json_decode($commandTester->getDisplay(), true) as $row) {
            $rows[$row[0]] = $row;
        }

        $this->assertSame('enabled', $rows['Yireo_ExtensionChecker'][1]);
        $this->assertSame('enabled', $rows['Magento_Catalog'][1]);
        $this->assertNotSame('', $rows['Yireo_ExtensionChecker'][3]);
    }

    private function getCommand(string $commandClass): Command
    {
        return ObjectManager::getInstance()->create($commandClass);
    }

    private function getModulePath(): string
    {
        return ObjectManager::getInstance()->get(ComponentRegistrar::class)
            ->getPath(ComponentRegistrar::MODULE, 'Yireo_ExtensionChecker');
    }
}
