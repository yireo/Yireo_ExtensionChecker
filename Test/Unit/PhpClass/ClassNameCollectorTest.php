<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\PhpClass;

use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Exception\NoClassNameException;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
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

    public function testUnloadableTestClassesAreOnlyReportedAsDebug(): void
    {
        mkdir($this->moduleDir . '/Test/Integration', 0777, true);
        $testFile = $this->moduleDir . '/Test/Integration/FooTest.php';
        file_put_contents(
            $testFile,
            "<?php\nnamespace Acme\\Example\\Test\\Integration;\nclass FooTest extends \\Magento\\TestFramework\\TestCase\\AbstractController {}\n"
        );

        $classInspector = $this->createMock(ClassInspector::class);
        $classInspector->method('setClassName')
            ->willThrowException(new NoClassNameException('Class does not exist'));

        $messageBucket = $this->createMock(MessageBucket::class);
        $messageBucket->expects($this->never())->method('add');
        $messageBucket->expects($this->once())->method('debug')
            ->with($this->stringContains('Acme\Example\Test\Integration\FooTest'));

        $collector = new ClassNameCollector($classInspector, $messageBucket);
        $classNames = $collector->getClassNamesFromFiles([$testFile]);

        try {
            $this->assertSame(['Acme\Example\Test\Integration\FooTest'], $classNames);
            $this->assertSame([], $collector->getDependentClassesFromClasses($classNames));
        } finally {
            unlink($testFile);
            rmdir($this->moduleDir . '/Test/Integration');
            rmdir($this->moduleDir . '/Test');
        }
    }

    public function testUnloadableProductionClassesAreReportedAsException(): void
    {
        $classInspector = $this->createMock(ClassInspector::class);
        $classInspector->method('setClassName')
            ->willThrowException(new NoClassNameException('Class does not exist'));

        $messageBucket = $this->createMock(MessageBucket::class);
        $messageBucket->expects($this->never())->method('debug');
        $messageBucket->expects($this->once())->method('add')
            ->with($this->stringContains('Acme\Example\Model\Foo'), MessageGroupLabels::GROUP_EXCEPTION);

        $collector = new ClassNameCollector($classInspector, $messageBucket);
        $classNames = $collector->getClassNamesFromFiles([$this->moduleDir . '/Model/Foo.php']);

        $this->assertSame([], $collector->getDependentClassesFromClasses($classNames));
    }
}
