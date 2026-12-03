<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\PhpClass;

use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\PhpClass\ClassInspector;
use Yireo\ExtensionChecker\PhpClass\ClassNameCollector;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;

class ClassNameCollectorModuleFolderTest extends TestCase
{
    use TemporaryFolder;

    public function testModuleInsideFilesFolderIsScanned()
    {
        $folder = $this->createTemporaryFolder([
            'Test/Integration/_files/Acme_Fixture/Model/Foo.php' => "<?php\nnamespace Acme\\Fixture\\Model;\nclass Foo {}\n",
            'Test/Integration/_files/Acme_Fixture/Test/Fixture/Bar.php' => "<?php\nnamespace Acme\\Fixture\\Test\\Fixture;\nclass Bar {}\n",
            'Test/Integration/_files/Acme_Fixture/Test/Eris/FooTest.php' => "<?php\nnamespace Acme\\Fixture\\Test\\Eris;\nclass FooTest {}\n",
            'Test/Integration/_files/Acme_Fixture/Test/Integration/_files/baz.php' => "<?php\nreturn [];\n",
        ]);
        $moduleFolder = realpath($folder) . '/Test/Integration/_files/Acme_Fixture';

        $classNames = $this->getClassNameCollector()->getClassNamesFromFiles([
            $moduleFolder . '/Model/Foo.php',
            $moduleFolder . '/Test/Fixture/Bar.php',
            $moduleFolder . '/Test/Eris/FooTest.php',
            $moduleFolder . '/Test/Integration/_files/baz.php',
        ], $moduleFolder);

        $this->assertSame(['Acme\Fixture\Model\Foo'], $classNames);
    }

    public function testFilesFolderIsSkippedWithoutModuleFolder()
    {
        $folder = $this->createTemporaryFolder([
            '_files/Model/Foo.php' => "<?php\nnamespace Acme\\Fixture\\Model;\nclass Foo {}\n",
        ]);

        $this->assertSame([], $this->getClassNameCollector()->getClassNamesFromFiles([$folder . '/_files/Model/Foo.php']));
    }

    private function getClassNameCollector(): ClassNameCollector
    {
        return new ClassNameCollector($this->createStub(ClassInspector::class), $this->createStub(MessageBucket::class));
    }
}
