<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\PhpClass\ClassInspector;

use Magento\Framework\Console\CommandListInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\HelpCommand;
use Symfony\Component\Console\Command\ListCommand;
use Yireo\ExtensionChecker\Console\Command\ListModulesCommand;
use Yireo\ExtensionChecker\Console\Command\ScanCommand;
use Yireo\ExtensionChecker\PhpClass\ClassInspector\ClassDetectorListing;
use Yireo\ExtensionChecker\PhpClass\ClassInspector\CommandClassDetector;

class CommandClassDetectorTest extends TestCase
{
    public function testReturnsNoClassNamesWithoutFindCalls()
    {
        $commandList = $this->createMock(CommandListInterface::class);
        $commandList->expects($this->never())->method('getCommands');

        $detector = new CommandClassDetector($commandList);
        $this->assertSame([], $detector->getClassNames('<?php $this->getApplication()->run();'));
    }

    public function testReturnsClassNamesOfFoundCommands()
    {
        $scanCommand = $this->getCommandMock(ScanCommand::class, 'yireo_extensionchecker:scan');
        $listModulesCommand = $this->getCommandMock(
            ListModulesCommand::class,
            'yireo_extensionchecker:list:modules',
            ['yireo_extensionchecker:modules']
        );

        $commandList = $this->createMock(CommandListInterface::class);
        $commandList->expects($this->once())->method('getCommands')->willReturn([$scanCommand, $listModulesCommand]);

        $detector = new CommandClassDetector($commandList);
        $classNames = $detector->getClassNames(<<<'PHP'
<?php
$this->getApplication()->find('yireo_extensionchecker:scan')->run($input, $output);
$this->getApplication()->find('yireo_extensionchecker:list:modules');
$this->getApplication()->find('unknown:command');
$this->getApplication()->find($dynamicName);
PHP);

        $this->assertSame([get_class($scanCommand), get_class($listModulesCommand)], $classNames);

        $this->assertSame(
            [get_class($listModulesCommand)],
            $detector->getClassNames("->find('yireo_extensionchecker:modules')")
        );
    }

    public function testMatchesSingleQuotesDoubleQuotesAndWhitespace()
    {
        $commandList = $this->createMock(CommandListInterface::class);
        $commandList->method('getCommands')->willReturn([
            $this->getCommandMock(ScanCommand::class, 'yireo_extensionchecker:scan'),
            $this->getCommandMock(ListModulesCommand::class, 'yireo_extensionchecker:list:modules'),
            $this->getCommandMock(ListModulesCommand::class, 'yireo_extensionchecker:list-classes'),
            $this->getCommandMock(ScanCommand::class, 'yireo_extensionchecker:mismatch'),
        ]);

        $detector = new CommandClassDetector($commandList);
        $classNames = $detector->getClassNames(<<<'PHP'
<?php
$application->find('yireo_extensionchecker:scan');
$application->find("yireo_extensionchecker:list:modules");
$application->find( 'yireo_extensionchecker:list-classes' );
$application->find('yireo_extensionchecker:mismatch");
$application->find("yireo_extensionchecker:$variable");
$application->find('yireo_extensionchecker:' . $suffix);
PHP);

        $this->assertCount(3, $classNames);
    }

    public function testIgnoresBuiltInSymfonyCommands()
    {
        $commandList = $this->createMock(CommandListInterface::class);
        $commandList->method('getCommands')->willReturn([
            new ListCommand(),
            new HelpCommand(),
            new Command('yireo_extensionchecker:scan'),
        ]);

        $detector = new CommandClassDetector($commandList);
        $classNames = $detector->getClassNames(<<<'PHP'
<?php
$collection->find('list');
$dom->find("help");
$application->find('yireo_extensionchecker:scan');
PHP);

        $this->assertSame([], $classNames);
    }

    public function testReturnsNoClassNamesWhenCommandListFails()
    {
        $commandList = $this->createMock(CommandListInterface::class);
        $commandList->expects($this->once())
            ->method('getCommands')
            ->willThrowException(new \DomainException('Connection "default" is not defined'));

        $detector = new CommandClassDetector($commandList);
        $this->assertSame([], $detector->getClassNames("<?php \$ledger->find('another-landing-operation');"));
        $this->assertSame([], $detector->getClassNames("<?php \$application->find('yireo_extensionchecker:scan');"));
    }

    public function testIgnoresNonCommandFindCalls()
    {
        $commandList = $this->createMock(CommandListInterface::class);
        $commandList->method('getCommands')->willReturn([
            $this->getCommandMock(ScanCommand::class, 'yireo_extensionchecker:scan'),
        ]);

        $detector = new CommandClassDetector($commandList);
        $this->assertSame([], $detector->getClassNames("<?php \$ledger->find('another-landing-operation');"));
    }

    public function testClassDetectorListingContainsCommandClassDetector()
    {
        $detector = new CommandClassDetector($this->createMock(CommandListInterface::class));
        $this->assertSame([$detector], (new ClassDetectorListing($detector))->get());
    }

    private function getCommandMock(string $className, string $name, array $aliases = []): Command
    {
        $command = $this->getMockBuilder($className)->disableOriginalConstructor()->getMock();
        $command->method('getName')->willReturn($name);
        $command->method('getAliases')->willReturn($aliases);

        return $command;
    }
}
