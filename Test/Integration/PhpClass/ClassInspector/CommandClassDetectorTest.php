<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\PhpClass\ClassInspector;

use Magento\Framework\App\ObjectManager;
use PHPUnit\Framework\TestCase;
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
}
