<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\PhpClass;

use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\PhpClass\ClassInspector;
use Yireo\ExtensionChecker\PhpClass\ClassNameCollector;

class ClassNameCollectorTest extends TestCase
{
    private string $moduleDir;

    protected function setUp(): void
    {
        $this->moduleDir = sys_get_temp_dir() . '/extension-checker-' . uniqid();
        mkdir($this->moduleDir . '/Model', 0777, true);
        mkdir($this->moduleDir . '/view/whoops/views', 0777, true);
        file_put_contents($this->moduleDir . '/Model/Foo.php', "<?php\nnamespace Acme\\Example\\Model;\nclass Foo {}\n");
        file_put_contents($this->moduleDir . '/view/whoops/views/header.html.php', "<div><?= 'header' ?></div>\n");
    }

    protected function tearDown(): void
    {
        unlink($this->moduleDir . '/Model/Foo.php');
        unlink($this->moduleDir . '/view/whoops/views/header.html.php');
        rmdir($this->moduleDir . '/view/whoops/views');
        rmdir($this->moduleDir . '/view/whoops');
        rmdir($this->moduleDir . '/view');
        rmdir($this->moduleDir . '/Model');
        rmdir($this->moduleDir);
    }

    public function testPhpTemplatesInViewFolderAreSkipped(): void
    {
        $messageBucket = $this->createMock(MessageBucket::class);
        $messageBucket->expects($this->never())->method('add');
        $collector = new ClassNameCollector($this->createStub(ClassInspector::class), $messageBucket);

        $classNames = $collector->getClassNamesFromFiles([
            $this->moduleDir . '/Model/Foo.php',
            $this->moduleDir . '/view/whoops/views/header.html.php',
        ]);

        $this->assertSame(['Acme\Example\Model\Foo'], $classNames);
    }
}
