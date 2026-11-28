<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\File;

use Magento\Framework\Filesystem\Directory\ReadFactory as DirectoryReadFactory;
use Magento\Framework\Filesystem\DriverPool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\FinderFactory;
use Yireo\ExtensionChecker\File\FileCollector;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;

class FileCollectorTest extends TestCase
{
    use TemporaryFolder;

    public function testCollectsFilesBySuffixWithinFolder()
    {
        $folder = $this->createTemporaryFolder([
            'etc/module.xml' => '',
            'view/frontend/layout/default.xml' => '',
            'view/frontend/templates/foo.phtml' => '',
            'view/frontend/web/fooxml' => '',
        ]);

        $files = $this->getFileCollector('.xml', 'view')->getFilesFromModuleFolder($folder);

        $this->assertSame([realpath($folder . '/view/frontend/layout/default.xml')], $files);
    }

    public function testCollectsAllFilesWithoutSuffixOrFolder()
    {
        $folder = $this->createTemporaryFolder(['a.php' => '', 'b/c.xml' => '']);

        $files = $this->getFileCollector()->getFilesFromModuleFolder($folder);
        sort($files);

        $this->assertSame([realpath($folder . '/a.php'), realpath($folder . '/b/c.xml')], $files);
    }

    public function testMissingFolderReturnsNoFiles()
    {
        $folder = $this->createTemporaryFolder(['etc/module.xml' => '']);
        $this->assertSame([], $this->getFileCollector('.phtml', 'view')->getFilesFromModuleFolder($folder));
    }

    private function getFileCollector(string $fileSuffix = '', string $fileFolder = ''): FileCollector
    {
        $finderFactory = $this->getMockBuilder(FinderFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $finderFactory->method('create')->willReturnCallback(fn () => new Finder());

        return new FileCollector(
            $finderFactory,
            new DirectoryReadFactory(new DriverPool()),
            $fileSuffix,
            $fileFolder
        );
    }
}
