<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\PhpClass\ClassInspector;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Console\Cli;
use Magento\Framework\Console\CliFactory;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\HelpCommand;
use Symfony\Component\Console\Command\ListCommand;
use Symfony\Component\Console\Exception\CommandNotFoundException;
use Yireo\ExtensionChecker\Console\Command\ListModulesCommand;
use Yireo\ExtensionChecker\Console\Command\ScanCommand;
use Yireo\ExtensionChecker\PhpClass\ClassInspector\ClassDetectorListing;
use Yireo\ExtensionChecker\PhpClass\ClassInspector\CommandClassDetector;

class CommandClassDetectorTest extends TestCase
{
    private ?ObjectManagerInterface $originalObjectManager;

    protected function setUp(): void
    {
        $property = new ReflectionProperty(ObjectManager::class, '_instance');
        $this->originalObjectManager = $property->getValue();
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(ObjectManager::class, '_instance'))->setValue(null, $this->originalObjectManager);
        parent::tearDown();
    }

    public function testReturnsNoClassNamesWithoutFindCalls()
    {
        $cliFactory = $this->getCliFactory();
        $cliFactory->expects($this->never())->method('create');

        $detector = new CommandClassDetector($cliFactory);
        $this->assertSame([], $detector->getClassNames('<?php $this->getApplication()->run();'));
    }

    public function testReturnsClassNamesOfFoundCommands()
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        ObjectManager::setInstance($objectManager);

        $scanCommand = $this->getMockBuilder(ScanCommand::class)->disableOriginalConstructor()->getMock();
        $listModulesCommand = $this->getMockBuilder(ListModulesCommand::class)->disableOriginalConstructor()->getMock();
        $cli = $this->createMock(Cli::class);
        $cli->method('find')->willReturnCallback(
            fn (string $name) => match ($name) {
                'yireo_extensionchecker:scan' => $scanCommand,
                'yireo_extensionchecker:list:modules' => $listModulesCommand,
                default => throw new CommandNotFoundException('Not found'),
            }
        );

        $cliFactory = $this->getCliFactory();
        $cliFactory->expects($this->once())->method('create')->willReturnCallback(
            function () use ($cli) {
                ObjectManager::setInstance($this->createMock(ObjectManagerInterface::class));
                return $cli;
            }
        );

        $detector = new CommandClassDetector($cliFactory);
        $classNames = $detector->getClassNames(<<<'PHP'
<?php
$this->getApplication()->find('yireo_extensionchecker:scan')->run($input, $output);
$this->getApplication()->find('yireo_extensionchecker:list:modules');
$this->getApplication()->find('unknown:command');
$this->getApplication()->find($dynamicName);
PHP);

        $this->assertSame([get_class($scanCommand), get_class($listModulesCommand)], $classNames);
        $this->assertSame($objectManager, ObjectManager::getInstance(), 'Global ObjectManager is restored');

        $detector->getClassNames("->find('yireo_extensionchecker:list:modules')");
    }

    public function testMatchesSingleQuotesDoubleQuotesAndWhitespace()
    {
        ObjectManager::setInstance($this->createMock(ObjectManagerInterface::class));

        $foundNames = [];
        $cli = $this->createMock(Cli::class);
        $cli->method('find')->willReturnCallback(
            function (string $name) use (&$foundNames) {
                $foundNames[] = $name;
                return new Command($name);
            }
        );

        $cliFactory = $this->getCliFactory();
        $cliFactory->method('create')->willReturn($cli);

        $detector = new CommandClassDetector($cliFactory);
        $detector->getClassNames(<<<'PHP'
<?php
$application->find('yireo_extensionchecker:scan');
$application->find("yireo_extensionchecker:list:modules");
$application->find( 'yireo_extensionchecker:list-classes' );
$application->find('yireo_extensionchecker:mismatch");
$application->find("yireo_extensionchecker:$variable");
$application->find('yireo_extensionchecker:' . $suffix);
PHP);

        $this->assertSame([
            'yireo_extensionchecker:scan',
            'yireo_extensionchecker:list:modules',
            'yireo_extensionchecker:list-classes',
        ], $foundNames);
    }

    public function testIgnoresBuiltInSymfonyCommands()
    {
        ObjectManager::setInstance($this->createMock(ObjectManagerInterface::class));

        $cli = $this->createMock(Cli::class);
        $cli->method('find')->willReturnCallback(
            fn (string $name) => match ($name) {
                'list' => new ListCommand(),
                'help' => new HelpCommand(),
                default => new Command($name),
            }
        );

        $cliFactory = $this->getCliFactory();
        $cliFactory->method('create')->willReturn($cli);

        $detector = new CommandClassDetector($cliFactory);
        $classNames = $detector->getClassNames(<<<'PHP'
<?php
$collection->find('list');
$dom->find("help");
$application->find('yireo_extensionchecker:scan');
PHP);

        $this->assertSame([], $classNames);
    }

    public function testClassDetectorListingContainsCommandClassDetector()
    {
        $detector = new CommandClassDetector($this->getCliFactory());
        $this->assertSame([$detector], (new ClassDetectorListing($detector))->get());
    }

    private function getCliFactory(): CliFactory
    {
        return $this->getMockBuilder(CliFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
    }
}
