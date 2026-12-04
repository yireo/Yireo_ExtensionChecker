<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\Scan;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use RuntimeException;
use Yireo\ExtensionChecker\ComponentDetector\ComponentDetectorList;
use Yireo\ExtensionChecker\Composer\ComposerFile;
use Yireo\ExtensionChecker\Composer\ComposerFileProvider;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Exception\ComposerFileNotFoundException;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\Scan\Scan;
use Yireo\ExtensionChecker\Scan\ScanComposerFile;
use Yireo\ExtensionChecker\Scan\ScanComposerRequirements;
use Yireo\ExtensionChecker\Scan\ScanDeprecatedClasses;
use Yireo\ExtensionChecker\Scan\ScanModuleXmlDependencies;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class ScanTest extends TestCase
{
    public function testUnknownModuleThrowsException()
    {
        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->method('isKnown')->with('Foo_Unknown')->willReturn(false);

        $componentDetectorList = $this->createMock(ComponentDetectorList::class);
        $componentDetectorList->expects($this->never())->method('getComponentsByModuleName');

        $scan = $this->getScan(new RuntimeConfig(), $moduleInfo, $componentDetectorList);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Module "Foo_Unknown" is unknown');
        $scan->scan('Foo_Unknown', '');
    }

    public function testModuleNameIsResolvedFromPath()
    {
        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->expects($this->never())->method('isKnown');
        $moduleInfo->method('getModuleNameFromPath')->with('app/code/Foo/Bar')->willReturn('Foo_Bar');

        $components = [new Component('Magento_Catalog')];
        $componentDetectorList = $this->createMock(ComponentDetectorList::class);
        $componentDetectorList->expects($this->once())->method('getComponentsByModuleName')
            ->with('Foo_Bar')->willReturn($components);

        $scanModuleXmlDependencies = $this->createMock(ScanModuleXmlDependencies::class);
        $scanModuleXmlDependencies->expects($this->once())->method('scan')->with('Foo_Bar', $components);

        $scanComposerRequirements = $this->createMock(ScanComposerRequirements::class);
        $scanComposerRequirements->expects($this->once())->method('scan')->with('Foo_Bar', $components);

        $scan = $this->getScan(
            new RuntimeConfig(),
            $moduleInfo,
            $componentDetectorList,
            $scanModuleXmlDependencies,
            $scanComposerRequirements
        );
        $scan->scan('', 'app/code/Foo/Bar');
    }

    /**
     * @dataProvider getRuntimeFlags
     */
    #[DataProvider('getRuntimeFlags')]
    public function testOptionalScans(bool $hideDeprecated, bool $skipLicenseCheck)
    {
        $runtimeConfig = (new RuntimeConfig())->setHideDeprecated($hideDeprecated)->setSkipLicenseCheck($skipLicenseCheck);

        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->method('isKnown')->willReturn(true);

        $scanDeprecatedClasses = $this->createMock(ScanDeprecatedClasses::class);
        $scanDeprecatedClasses->expects($hideDeprecated ? $this->never() : $this->once())
            ->method('scan')->with('Foo_Bar');

        $scanComposerFile = $this->createMock(ScanComposerFile::class);
        $scanComposerFile->expects($skipLicenseCheck ? $this->never() : $this->once())
            ->method('scan')->with('Foo_Bar');

        $scan = $this->getScan(
            $runtimeConfig,
            $moduleInfo,
            null,
            null,
            null,
            $scanDeprecatedClasses,
            $scanComposerFile
        );
        $scan->scan('Foo_Bar', '');
    }

    /**
     * @dataProvider getComposerFileProblems
     */
    #[DataProvider('getComposerFileProblems')]
    public function testComposerScansAreSkippedWithoutReadableComposerFile(
        RuntimeException $exception,
        string $expectedMessage,
        string $expectedSuggestion
    ) {
        $moduleInfo = $this->createMock(ModuleInfo::class);
        $moduleInfo->method('isKnown')->willReturn(true);

        $scanModuleXmlDependencies = $this->createMock(ScanModuleXmlDependencies::class);
        $scanModuleXmlDependencies->expects($this->once())->method('scan');
        $scanDeprecatedClasses = $this->createMock(ScanDeprecatedClasses::class);
        $scanDeprecatedClasses->expects($this->once())->method('scan');
        $scanComposerRequirements = $this->createMock(ScanComposerRequirements::class);
        $scanComposerRequirements->expects($this->never())->method('scan');
        $scanComposerFile = $this->createMock(ScanComposerFile::class);
        $scanComposerFile->expects($this->never())->method('scan');

        $composerFileProvider = $this->createMock(ComposerFileProvider::class);
        $composerFileProvider->method('getComposerFileByModuleName')->willThrowException($exception);

        $messageBucket = $this->createMock(MessageBucket::class);
        $messageBucket->expects($this->once())->method('add')->with(
            $expectedMessage,
            MessageGroupLabels::GROUP_COMPOSER_ISSUES,
            $expectedSuggestion,
            'Foo_Bar'
        );

        $scan = $this->getScan(
            new RuntimeConfig(),
            $moduleInfo,
            null,
            $scanModuleXmlDependencies,
            $scanComposerRequirements,
            $scanDeprecatedClasses,
            $scanComposerFile,
            $composerFileProvider,
            $messageBucket
        );
        $scan->scan('Foo_Bar', '');
    }

    public static function getComposerFileProblems(): array
    {
        return [
            'missing composer.json' => [
                new ComposerFileNotFoundException('Not found'),
                'No composer.json found for this module',
                'Add a composer.json file to the module',
            ],
            'unparsable composer.json' => [
                new RuntimeException('Syntax error'),
                'Composer file could not be parsed',
                'Syntax error',
            ],
        ];
    }

    public static function getRuntimeFlags(): array
    {
        return [
            'all scans' => [false, false],
            'hide deprecated' => [true, false],
            'skip license check' => [false, true],
            'both skipped' => [true, true],
        ];
    }

    private function getScan(
        RuntimeConfig $runtimeConfig,
        ModuleInfo $moduleInfo,
        ?ComponentDetectorList $componentDetectorList = null,
        ?ScanModuleXmlDependencies $scanModuleXmlDependencies = null,
        ?ScanComposerRequirements $scanComposerRequirements = null,
        ?ScanDeprecatedClasses $scanDeprecatedClasses = null,
        ?ScanComposerFile $scanComposerFile = null,
        ?ComposerFileProvider $composerFileProvider = null,
        ?MessageBucket $messageBucket = null
    ): Scan {
        if ($componentDetectorList === null) {
            $componentDetectorList = $this->createMock(ComponentDetectorList::class);
            $componentDetectorList->method('getComponentsByModuleName')->willReturn([]);
        }

        return new Scan(
            $moduleInfo,
            $componentDetectorList,
            $scanModuleXmlDependencies ?? $this->createMock(ScanModuleXmlDependencies::class),
            $scanDeprecatedClasses ?? $this->createMock(ScanDeprecatedClasses::class),
            $scanComposerRequirements ?? $this->createMock(ScanComposerRequirements::class),
            $scanComposerFile ?? $this->createMock(ScanComposerFile::class),
            $runtimeConfig,
            $composerFileProvider ?? $this->getComposerFileProvider(),
            $messageBucket ?? $this->createMock(MessageBucket::class)
        );
    }

    private function getComposerFileProvider(): ComposerFileProvider
    {
        $composerFile = $this->createMock(ComposerFile::class);
        $composerFile->method('getData')->willReturn(['name' => 'foo/bar']);
        $composerFileProvider = $this->createMock(ComposerFileProvider::class);
        $composerFileProvider->method('getComposerFileByModuleName')->willReturn($composerFile);

        return $composerFileProvider;
    }
}
