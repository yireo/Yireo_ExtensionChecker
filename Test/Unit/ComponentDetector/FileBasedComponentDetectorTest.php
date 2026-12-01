<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\ComponentDetector;

use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Filesystem\File\ReadFactory as FileReadFactory;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\ComponentCollector\JsComponentCollector;
use Yireo\ExtensionChecker\ComponentCollector\KoTemplateComponentCollector;
use Yireo\ExtensionChecker\ComponentCollector\LayoutComponentCollector;
use Yireo\ExtensionChecker\ComponentCollector\TemplateComponentCollector;
use Yireo\ExtensionChecker\ComponentCollector\XmlComponentCollector;
use Yireo\ExtensionChecker\ComponentDetector\JsComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\LayoutComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\PhpFileComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\TemplateComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\XmlComponentDetector;
use Yireo\ExtensionChecker\File\FileCollectorInterface;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class FileBasedComponentDetectorTest extends TestCase
{
    use TemporaryFolder;

    public function testLayoutDetectorMergesComponentsOfAllFiles()
    {
        $collector = $this->createMock(LayoutComponentCollector::class);
        $collector->method('getComponentsFromFile')->willReturnMap([
            ['/module/view/a.xml', [new Component('Foo_A')]],
            ['/module/view/b.xml', [new Component('Foo_B'), new Component('Foo_C')]],
        ]);

        $detector = new LayoutComponentDetector(
            $this->getFileCollector('/module', ['/module/view/a.xml', '/module/view/b.xml']),
            $this->getModuleInfo('/module'),
            $collector
        );

        $this->assertSame(['Foo_A', 'Foo_B', 'Foo_C'], $this->getNames($detector->getComponentsByModuleName('Foo_Bar')));
    }

    public function testTemplateDetectorMergesComponentsOfAllFiles()
    {
        $collector = $this->createMock(TemplateComponentCollector::class);
        $collector->method('getComponentsFromFile')->willReturnMap([
            ['/module/view/a.phtml', [new Component('Foo_A')]],
            ['/module/view/b.phtml', []],
        ]);

        $detector = new TemplateComponentDetector(
            $this->getFileCollector('/module', ['/module/view/a.phtml', '/module/view/b.phtml']),
            $this->getModuleInfo('/module'),
            $collector
        );

        $this->assertSame(['Foo_A'], $this->getNames($detector->getComponentsByModuleName('Foo_Bar')));
    }

    public function testXmlDetectorOnlyScansEtcFolderAndSkipsModuleXml()
    {
        $collector = $this->createMock(XmlComponentCollector::class);
        $collector->expects($this->exactly(2))->method('getComponentsFromFile')->willReturnMap([
            ['/module/etc/di.xml', [new Component('Foo_Di')]],
            ['/module/etc/frontend/routes.xml', [new Component('Foo_Routes')]],
        ]);

        $detector = new XmlComponentDetector(
            $this->getFileCollector('/module/etc', [
                '/module/etc/di.xml',
                '/module/etc/module.xml',
                '/module/etc/frontend/routes.xml',
            ]),
            $this->getModuleInfo('/module'),
            $collector
        );

        $this->assertSame(['Foo_Di', 'Foo_Routes'], $this->getNames($detector->getComponentsByModuleName('Foo_Bar')));
    }

    public function testPhpFileDetectorPassesEveryFileToEveryParser()
    {
        $folder = $this->createTemporaryFolder(['a.php' => 'contents A', 'b.php' => 'contents B']);
        $parser = new class {
            public array $contents = [];

            public function getComponents(string $contents): array
            {
                $this->contents[] = $contents;
                return [new Component('Parsed_' . substr($contents, -1))];
            }
        };

        $detector = new PhpFileComponentDetector(
            $this->getFileCollector($folder, [$folder . '/a.php', $folder . '/b.php']),
            $this->getModuleInfo($folder),
            new FileReadFactory(new DriverPool()),
            [$parser]
        );

        $this->assertSame(['Parsed_A', 'Parsed_B'], $this->getNames($detector->getComponentsByModuleName('Foo_Bar')));
        $this->assertSame(['contents A', 'contents B'], $parser->contents);
    }

    public function testPhpFileDetectorWithoutParsersFindsNothing()
    {
        $folder = $this->createTemporaryFolder(['a.php' => '<?php']);
        $detector = new PhpFileComponentDetector(
            $this->getFileCollector($folder, [$folder . '/a.php']),
            $this->getModuleInfo($folder),
            new FileReadFactory(new DriverPool())
        );

        $this->assertSame([], $detector->getComponentsByModuleName('Foo_Bar'));
    }

    public function testJsDetectorMergesJsAndKoTemplateComponents()
    {
        $jsCollector = $this->createMock(JsComponentCollector::class);
        $jsCollector->method('getComponentsFromFile')->willReturnMap([
            ['/module/view/frontend/web/js/a.js', [new Component('Foo_A')]],
            ['/module/view/frontend/requirejs-config.js', [new Component('Foo_B')]],
        ]);

        $koCollector = $this->createMock(KoTemplateComponentCollector::class);
        $koCollector->expects($this->once())->method('getComponentsFromFile')
            ->with('/module/view/frontend/web/template/c.html')
            ->willReturn([new Component('Foo_C')]);

        $detector = new JsComponentDetector(
            $this->getFileCollector('/module', [
                '/module/view/frontend/web/js/a.js',
                '/module/view/frontend/requirejs-config.js',
            ]),
            $this->getFileCollector('/module', [
                '/module/view/frontend/web/template/c.html',
                '/module/view/frontend/web/html/d.html',
            ]),
            $this->getModuleInfo('/module'),
            $jsCollector,
            $koCollector
        );

        $this->assertSame(['Foo_A', 'Foo_B', 'Foo_C'], $this->getNames($detector->getComponentsByModuleName('Foo_Bar')));
    }

    private function getFileCollector(string $expectedFolder, array $files): FileCollectorInterface
    {
        $fileCollector = $this->createMock(FileCollectorInterface::class);
        $fileCollector->expects($this->once())
            ->method('getFilesFromModuleFolder')
            ->with($expectedFolder)
            ->willReturn($files);

        return $fileCollector;
    }

    private function getModuleInfo(string $moduleFolder): ModuleInfo
    {
        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->method('getModuleFolder')->with('Foo_Bar')->willReturn($moduleFolder);

        return $moduleInfo;
    }

    private function getNames(array $components): array
    {
        return array_values(array_map(fn (Component $component) => $component->getComponentName(), $components));
    }
}
