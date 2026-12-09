<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\PhpClass\ClassInspector;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Console\CommandListInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Yireo\ExtensionChecker\Console\Command\ScanCommand;
use Yireo\ExtensionChecker\PhpClass\ClassInspector\ClassDetectorListing;
use Yireo\ExtensionChecker\PhpClass\ClassInspector\CommandClassDetector;

class CommandClassDetectorTest extends TestCase
{
    public function testResolvesCommandNamesToClasses()
    {
        $objectManager = ObjectManager::getInstance();
        $detector = $objectManager->create(CommandClassDetector::class);

        $classNames = $detector->getClassNames(<<<'PHP'
<?php
$this->getApplication()->find('yireo_extensionchecker:scan')->run($input, $output);
$this->getApplication()->find('yireo_extensionchecker:does-not-exist');
PHP);

        $this->assertSame($objectManager, ObjectManager::getInstance());
        $this->assertCount(1, $classNames);
        $this->assertTrue(is_a($classNames[0], ScanCommand::class, true), $classNames[0]);
    }

    public function testResolvesDoubleQuotedNamesAndIgnoresBuiltInCommands()
    {
        $detector = ObjectManager::getInstance()->create(CommandClassDetector::class);

        $classNames = $detector->getClassNames(<<<'PHP'
<?php
$this->getApplication()->find("yireo_extensionchecker:scan");
$this->getApplication()->find('list');
$this->getApplication()->find('help');
PHP);

        $this->assertCount(1, $classNames);
        $this->assertTrue(is_a($classNames[0], ScanCommand::class, true), $classNames[0]);
    }

    public function testListingUsesProxy()
    {
        $detectors = ObjectManager::getInstance()->get(ClassDetectorListing::class)->get();

        $this->assertCount(1, $detectors);
        $this->assertInstanceOf(CommandClassDetector\Proxy::class, $detectors[0]);
    }

    public function testDetectorUsesCommandListProxy()
    {
        $detector = ObjectManager::getInstance()->create(CommandClassDetector::class);

        $this->assertInstanceOf(CommandListInterface\Proxy::class, $this->getCommandList($detector));
    }

    public function testCommandListIsNotLoadedWithoutFindCalls()
    {
        $commandList = ObjectManager::getInstance()->create(CommandListInterface\Proxy::class);
        $detector = ObjectManager::getInstance()->create(CommandClassDetector::class, ['commandList' => $commandList]);

        $classNames = $detector->getClassNames('<?php $this->getApplication()->run($input, $output);');

        $this->assertSame([], $classNames);
        $this->assertNull($this->getProxySubject($commandList));
    }

    public function testCommandListIsLoadedWithFindCalls()
    {
        $commandList = ObjectManager::getInstance()->create(CommandListInterface\Proxy::class);
        $detector = ObjectManager::getInstance()->create(CommandClassDetector::class, ['commandList' => $commandList]);

        $classNames = $detector->getClassNames("<?php \$this->getApplication()->find('yireo_extensionchecker:scan');");

        $this->assertInstanceOf(CommandListInterface::class, $this->getProxySubject($commandList));
        $this->assertCount(1, $classNames);
        $this->assertTrue(is_a($classNames[0], ScanCommand::class, true), $classNames[0]);
    }

    private function getCommandList(CommandClassDetector $detector): CommandListInterface
    {
        return (new ReflectionProperty(CommandClassDetector::class, 'commandList'))->getValue($detector);
    }

    private function getProxySubject(CommandListInterface $commandList): ?CommandListInterface
    {
        return (new ReflectionProperty(CommandListInterface\Proxy::class, '_subject'))->getValue($commandList);
    }
}
