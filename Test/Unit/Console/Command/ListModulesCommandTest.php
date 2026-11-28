<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\Console\Command;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Filesystem\File\ReadFactory;
use Magento\Framework\Module\ModuleList;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ExtensionChecker\Composer\ComposerFile;
use Yireo\ExtensionChecker\Composer\ComposerFileFactory;
use Yireo\ExtensionChecker\Composer\ComposerProvider;
use Yireo\ExtensionChecker\Console\Command\ListModulesCommand;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;

class ListModulesCommandTest extends TestCase
{
    use TemporaryFolder;

    public function testListsModulesWithStatusAndVersions()
    {
        $commandTester = new CommandTester($this->getCommand());

        $this->assertSame(0, $commandTester->execute(['--format' => 'json']));
        $this->assertSame([
            ['Foo_Versioned', 'enabled', '1.0.0', '2.3.4'],
            ['Foo_Unversioned', 'enabled', '-', '5.6.7'],
            ['Foo_Parent', 'disabled', '-', '8.9.0'],
            ['Foo_NoComposer', 'disabled', '-', ''],
        ], json_decode($commandTester->getDisplay(), true));
    }

    public function testListsModulesAsTable()
    {
        $commandTester = new CommandTester($this->getCommand());

        $this->assertSame(0, $commandTester->execute([]));
        $display = $commandTester->getDisplay();
        $this->assertStringContainsString('Composer Version', $display);
        $this->assertMatchesRegularExpression('/Foo_Versioned\s+\|\s+enabled\s+\|\s+1\.0\.0\s+\|\s+2\.3\.4/', $display);
        $this->assertMatchesRegularExpression('/Foo_NoComposer\s+\|\s+disabled/', $display);
    }

    private function getCommand(): ListModulesCommand
    {
        $folder = $this->createTemporaryFolder([
            'versioned/composer.json' => '{"name":"foo/versioned","version":"2.3.4"}',
            'unversioned/composer.json' => '{"name":"foo/unversioned"}',
            'parent/composer.json' => '{"name":"foo/parent"}',
            'parent/src/registration.php' => '<?php',
            'nocomposer/registration.php' => '<?php',
        ]);

        $paths = [
            'Foo_Versioned' => $folder . '/versioned',
            'Foo_Unversioned' => $folder . '/unversioned',
            'Foo_Parent' => $folder . '/parent/src',
            'Foo_NoComposer' => $folder . '/nocomposer',
        ];

        $componentRegistrar = $this->createMock(ComponentRegistrar::class);
        $componentRegistrar->method('getPaths')->with(ComponentRegistrar::MODULE)->willReturn($paths);
        $componentRegistrar->method('getPath')->willReturnCallback(fn (string $type, string $name) => $paths[$name]);

        $moduleList = $this->createMock(ModuleList::class);
        $moduleList->method('getOne')->willReturnMap([
            ['Foo_Versioned', ['name' => 'Foo_Versioned', 'setup_version' => '1.0.0']],
            ['Foo_Unversioned', ['name' => 'Foo_Unversioned']],
            ['Foo_Parent', null],
            ['Foo_NoComposer', null],
        ]);

        $composerFileFactory = $this->createMock(ComposerFileFactory::class);
        $composerFileFactory->method('create')->willReturnCallback(
            fn (string $file) => new ComposerFile(new ReadFactory(new DriverPool()), new Json(), $file)
        );

        $composerProvider = $this->createMock(ComposerProvider::class);
        $composerProvider->method('getVersionByComposerName')->willReturnMap([
            ['foo/unversioned', '5.6.7'],
            ['foo/parent', '8.9.0'],
        ]);

        return new ListModulesCommand($componentRegistrar, $moduleList, $composerFileFactory, $composerProvider);
    }
}
