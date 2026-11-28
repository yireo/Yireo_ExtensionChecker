<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\PhpClass;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\FinderFactory;
use Yireo\ExtensionChecker\Exception\NoFilesFoundException;
use Yireo\ExtensionChecker\PhpClass\FileCollector;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;

class FileCollectorTest extends TestCase
{
    use TemporaryFolder;

    public function testCollectsOnlyPhpFiles()
    {
        $folder = $this->createTemporaryFolder([
            'registration.php' => '<?php',
            'Model/Foo.php' => '<?php',
            'etc/module.xml' => '',
            'view/frontend/templates/foo.phtml' => '',
            'README.md' => '',
        ]);

        $files = $this->getFileCollector()->getFilesFromFolder($folder);
        sort($files);

        $this->assertSame([realpath($folder . '/Model/Foo.php'), realpath($folder . '/registration.php')], $files);
    }

    public function testThrowsExceptionWithoutPhpFiles()
    {
        $folder = $this->createTemporaryFolder(['etc/module.xml' => '']);

        $this->expectException(NoFilesFoundException::class);
        $this->getFileCollector()->getFilesFromFolder($folder);
    }

    private function getFileCollector(): FileCollector
    {
        $finderFactory = $this->getMockBuilder(FinderFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $finderFactory->method('create')->willReturnCallback(fn () => new Finder());

        return new FileCollector($finderFactory);
    }
}
