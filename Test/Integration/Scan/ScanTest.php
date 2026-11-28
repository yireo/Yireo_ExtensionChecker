<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\Scan;

use InvalidArgumentException;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Registry;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Message\Message;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\PhpClass\ModuleCollector;
use Yireo\ExtensionChecker\Scan\Scan;
use Yireo\ExtensionChecker\Scan\ScanDeprecatedClasses;

class ScanTest extends TestCase
{
    protected function setUp(): void
    {
        $this->getMessageBucket()->clean();
    }

    protected function tearDown(): void
    {
        $this->getMessageBucket()->clean();
        ObjectManager::getInstance()->get(RuntimeConfig::class)
            ->setHideDeprecated(false)
            ->setHideNeedless(false)
            ->setSkipLicenseCheck(false);
        parent::tearDown();
    }

    public function testScanThisModuleByName()
    {
        ObjectManager::getInstance()->get(Scan::class)->scan('Yireo_ExtensionChecker', '');

        $groups = array_keys((new MessageGroupLabels())->get());
        foreach ($this->getMessageBucket()->getMessages() as $message) {
            $this->assertContains($message->getGroup(), $groups);
            $this->assertNotSame(MessageGroupLabels::GROUP_EXCEPTION, $message->getGroup(), $message->getMessage());
            $this->assertNotSame(MessageGroupLabels::GROUP_MISSING_MODULEXML_DEP, $message->getGroup(), $message->getMessage());
        }
    }

    public function testScanThisModuleByPathEqualsScanByName()
    {
        $objectManager = ObjectManager::getInstance();
        $objectManager->get(RuntimeConfig::class)->setSkipLicenseCheck(true)->setHideDeprecated(true);
        $scan = $objectManager->get(Scan::class);

        $scan->scan('Yireo_ExtensionChecker', '');
        $byName = $this->getMessageArrays();
        $this->getMessageBucket()->clean();

        $path = $objectManager->get(ComponentRegistrar::class)
            ->getPath(ComponentRegistrar::MODULE, 'Yireo_ExtensionChecker');
        $scan->scan('', $path);

        $this->assertSame($byName, $this->getMessageArrays());
    }

    public function testScanUnknownModuleThrowsException()
    {
        $this->expectException(InvalidArgumentException::class);
        ObjectManager::getInstance()->get(Scan::class)->scan('Foo_Unknown', '');
    }

    public function testScanDeprecatedClassesWithRealClassInspector()
    {
        $moduleCollector = $this->createMock(ModuleCollector::class);
        $moduleCollector->method('getClassNamesFromModule')->willReturn([
            Registry::class,
            Scan::class,
            'Foo\DoesNotExist',
        ]);

        $scan = ObjectManager::getInstance()->create(ScanDeprecatedClasses::class, ['moduleCollector' => $moduleCollector]);
        $scan->scan('Foo_Bar');

        $this->assertSame([[
            'message' => 'Usage of class "' . Registry::class . '" is deprecated',
            'group' => MessageGroupLabels::GROUP_PHP_DEPRECATED,
            'suggestion' => '',
            'module' => 'Foo_Bar',
        ]], $this->getMessageArrays());
    }

    private function getMessageArrays(): array
    {
        return array_map(fn (Message $message) => $message->toArray(), $this->getMessageBucket()->getMessages());
    }

    private function getMessageBucket(): MessageBucket
    {
        return ObjectManager::getInstance()->get(MessageBucket::class);
    }
}
