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

    public function testFiltersByNamePatternsAndSkipsExcludedFoldersAndLargeFiles()
    {
        $folder = $this->createTemporaryFolder([
            'view/frontend/requirejs-config.js' => 'var config = {};',
            'view/frontend/web/js/foo.js' => 'define([]);',
            'view/frontend/web/js/foo.min.js' => 'define([]);',
            'view/frontend/web/js/large.js' => str_repeat('a', 2048),
            'view/frontend/web/css/foo.css' => '',
            'view/frontend/tailwind/node_modules/foo/index.js' => '',
            'view/frontend/web/bower_components/foo/index.js' => '',
        ]);

        $files = $this->getFileCollector('', 'view', ['*.js'], ['*.min.js'], ['node_modules', 'bower_components'], 1024)
            ->getFilesFromModuleFolder($folder);
        sort($files);

        $this->assertSame([
            realpath($folder . '/view/frontend/requirejs-config.js'),
            realpath($folder . '/view/frontend/web/js/foo.js'),
        ], $files);
    }

    public function testExcludesNodeModulesByDefault()
    {
        $folder = $this->createTemporaryFolder([
            'view/frontend/templates/foo.phtml' => '',
            'view/frontend/tailwind/node_modules/foo/bar.phtml' => '',
        ]);

        $files = $this->getFileCollector('.phtml', 'view')->getFilesFromModuleFolder($folder);

        $this->assertSame([realpath($folder . '/view/frontend/templates/foo.phtml')], $files);
    }

    public function testSkipsFilesOutsideOfSearchFolderOnlyWhenConfigured()
    {
        $outsideFolder = $this->createTemporaryFolder(['secret.js' => 'define([]);']);
        $folder = $this->createTemporaryFolder(['view/frontend/web/js/foo.js' => '']);
        symlink($outsideFolder . '/secret.js', $folder . '/view/frontend/web/js/link.js');

        $restricted = $this->getFileCollector('.js', 'view', [], [], [], 0, true)->getFilesFromModuleFolder($folder);
        $this->assertSame([realpath($folder . '/view/frontend/web/js/foo.js')], $restricted);

        $unrestricted = $this->getFileCollector('.js', 'view')->getFilesFromModuleFolder($folder);
        $this->assertContains(realpath($outsideFolder . '/secret.js'), $unrestricted);
    }

    private function getFileCollector(
        string $fileSuffix = '',
        string $fileFolder = '',
        ?array $fileNamePatterns = null,
        ?array $excludedFileNamePatterns = null,
        ?array $excludedFolders = null,
        ?int $maxFileSize = null,
        ?bool $skipExternalFiles = null
    ): FileCollector {
        $arguments = array_filter([
            'fileNamePatterns' => $fileNamePatterns,
            'excludedFileNamePatterns' => $excludedFileNamePatterns,
            'excludedFolders' => $excludedFolders,
            'maxFileSize' => $maxFileSize,
            'skipExternalFiles' => $skipExternalFiles,
        ], fn ($value) => $value !== null);

        $finderFactory = $this->getMockBuilder(FinderFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $finderFactory->method('create')->willReturnCallback(fn () => new Finder());

        return new FileCollector(
            $finderFactory,
            new DirectoryReadFactory(new DriverPool()),
            $fileSuffix,
            $fileFolder,
            ...$arguments
        );
    }
}
