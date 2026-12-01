<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\Util;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\Directory\ReadFactory as DirectoryReadFactory;
use Magento\Framework\Filesystem\DirectoryList;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\Module\ModuleList;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Exception\ModuleNotFoundException;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;
use Yireo\ExtensionChecker\Util\ModuleInfo;
use Yireo\ExtensionChecker\Util\OtherModuleInfo;

class ModuleInfoTest extends TestCase
{
    use TemporaryFolder;

    public function testGetModuleInfoOfEnabledModuleUsesModuleList()
    {
        $moduleList = $this->createMock(ModuleList::class);
        $moduleList->method('getOne')->with('Foo_Enabled')->willReturn([
            'name' => 'Foo_Enabled',
            'setup_version' => '1.0.0',
            'sequence' => ['Magento_Store'],
        ]);

        $moduleInfo = $this->getModuleInfo($moduleList, ['Foo_Enabled' => '/path/to/Foo_Enabled']);

        $this->assertSame([
            'name' => 'Foo_Enabled',
            'setup_version' => '1.0.0',
            'sequence' => ['Magento_Store'],
            'path' => '/path/to/Foo_Enabled',
        ], $moduleInfo->getModuleInfo('Foo_Enabled'));
    }

    public function testGetModuleInfoOfDisabledModuleFallsBackToModuleXml()
    {
        $moduleFolder = $this->createTemporaryFolder([
            'registration.php' => '<?php',
            'etc/module.xml' => '<config><module name="Foo_Disabled">'
                . '<sequence><module name="Magento_Catalog"/></sequence></module></config>',
        ]);

        $moduleList = $this->createMock(ModuleList::class);
        $moduleList->method('getOne')->willReturn(null);

        $moduleInfo = $this->getModuleInfo($moduleList, ['Foo_Disabled' => $moduleFolder]);

        $this->assertSame([
            'path' => $moduleFolder,
            'name' => 'Foo_Disabled',
            'setup_version' => '',
            'sequence' => ['Magento_Catalog'],
        ], $moduleInfo->getModuleInfo('Foo_Disabled'));
        $this->assertSame($moduleFolder, $moduleInfo->getModuleFolder('Foo_Disabled'));
    }

    public function testGetModuleInfoOfUnregisteredModuleThrowsException()
    {
        $moduleList = $this->createMock(ModuleList::class);
        $moduleList->method('getOne')->willReturn(null);

        $this->expectException(ModuleNotFoundException::class);
        $this->expectExceptionMessage('Foo_Unknown');
        $this->getModuleInfo($moduleList, [])->getModuleInfo('Foo_Unknown');
    }

    public function testGetModuleNameByFilePrefersLongestModulePath()
    {
        $folder = $this->createTemporaryFolder([
            'Model/Outer.php' => '<?php',
            'nested/Model/Inner.php' => '<?php',
        ]);

        $moduleInfo = $this->getModuleInfo($this->createMock(ModuleList::class), [
            'Foo_Nested' => $folder . '/nested',
            'Foo_Outer' => $folder,
        ]);

        $this->assertSame('Foo_Outer', $moduleInfo->getModuleNameByFile($folder . '/Model/Outer.php'));
        $this->assertSame('Foo_Nested', $moduleInfo->getModuleNameByFile($folder . '/nested/Model/Inner.php'));
    }

    public function testGetModuleNameByFileReturnsNullWithoutMatch()
    {
        $folder = $this->createTemporaryFolder(['Model/Foo.php' => '<?php']);
        $moduleInfo = $this->getModuleInfo($this->createMock(ModuleList::class), [
            'Foo_Bar' => $folder . '/Foo',
        ]);

        $this->assertNull($moduleInfo->getModuleNameByFile($folder . '/Model/Foo.php'));
        $this->assertNull($moduleInfo->getModuleNameByFile($folder . '/FooBar/Model/Foo.php'));
    }

    public function testGetModuleNameByFileResolvesSymlinkedModulePath()
    {
        $folder = $this->createTemporaryFolder(['src/Configuration/Model/GeneralConfig.php' => '<?php']);
        $link = $folder . '-link';
        if (!@symlink($folder . '/src/Configuration', $link)) {
            $this->markTestSkipped('Unable to create symlink');
        }

        try {
            $moduleInfo = $this->getModuleInfo($this->createMock(ModuleList::class), [
                'Mainwebsite_Configuration' => $link,
            ]);

            $file = $folder . '/src/Configuration/Model/GeneralConfig.php';
            $this->assertSame('Mainwebsite_Configuration', $moduleInfo->getModuleNameByFile($file));
        } finally {
            unlink($link);
        }
    }

    private function getModuleInfo(ModuleList $moduleList, array $modulePaths): ModuleInfo
    {
        $componentRegistrar = $this->createMock(ComponentRegistrar::class);
        $componentRegistrar->method('getPaths')->willReturn($modulePaths);
        $componentRegistrar->method('getPath')->willReturnCallback(
            fn (string $type, string $moduleName) => $modulePaths[$moduleName] ?? null
        );

        return new ModuleInfo(
            $moduleList,
            $componentRegistrar,
            new File(),
            $this->createMock(DirectoryList::class),
            $this->createMock(DirectoryReadFactory::class),
            new OtherModuleInfo(new File(), $componentRegistrar)
        );
    }
}
