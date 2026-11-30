<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\PhpClass;

use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\PhpClass\ClassNameCollector;
use Yireo\ExtensionChecker\PhpClass\FileCollector;
use Yireo\ExtensionChecker\PhpClass\ModuleCollector;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class ModuleCollectorTest extends TestCase
{
    public function testGetClassNamesFromModule()
    {
        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->method('getModuleFolder')->with('Foo_Bar')->willReturn('/module');

        $fileCollector = $this->createMock(FileCollector::class);
        $fileCollector->method('getFilesFromFolder')->with('/module')->willReturn(['/module/Foo.php']);

        $classNameCollector = $this->createMock(ClassNameCollector::class);
        $classNameCollector->method('getClassNamesFromFiles')->with(['/module/Foo.php'], '/module')->willReturn(['Foo\Bar\Foo']);

        $moduleCollector = new ModuleCollector($moduleInfo, $fileCollector, $classNameCollector);
        $this->assertSame(['Foo\Bar\Foo'], $moduleCollector->getClassNamesFromModule('Foo_Bar'));
    }
}
