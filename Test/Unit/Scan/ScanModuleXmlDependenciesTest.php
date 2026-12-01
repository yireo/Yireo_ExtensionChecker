<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\Scan;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\ComponentDetector\ModuleXmlComponentDetector;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Message\Message;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\Scan\ScanModuleXmlDependencies;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;
use Yireo\ExtensionChecker\Util\CheckerConfiguration;

class ScanModuleXmlDependenciesTest extends TestCase
{
    use TemporaryFolder;

    private RuntimeConfig $runtimeConfig;
    private MessageBucket $messageBucket;

    protected function setUp(): void
    {
        $this->runtimeConfig = new RuntimeConfig();
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturnCallback(
            fn (string $className, array $arguments) => new Message(
                new MessageGroupLabels(),
                $arguments['message'],
                $arguments['group'],
                $arguments['suggestion'],
                $arguments['module']
            )
        );
        $this->messageBucket = new MessageBucket($objectManager, $this->runtimeConfig);
    }

    public function testReportsMissingModuleXmlEntry()
    {
        $this->getScan([])->scan('Foo_Bar', [$this->module('Magento_Catalog')]);

        $this->assertSame(
            ['GROUP_MISSING_MODULEXML_DEP' => ['Module "Magento_Catalog" has no module.xml entry']],
            $this->getMessagesByGroup()
        );
        $this->assertSame('Foo_Bar', $this->messageBucket->getMessages()[0]->getModule());
    }

    public function testSkipsLibrariesAndDevComponents()
    {
        $components = [
            new Component('magento/framework', ComponentRegistrar::LIBRARY, 'magento/framework'),
            new Component('Magento_Catalog', ComponentRegistrar::MODULE, 'magento/module-catalog', '', true, true),
        ];

        $this->getScan([])->scan('Foo_Bar', $components);

        $this->assertSame([], $this->messageBucket->getMessages());
    }

    public function testSkipsSoftRequirements()
    {
        $component = new Component('Hyva_Theme', ComponentRegistrar::MODULE, 'hyva-themes/magento2-theme-module');

        $this->getScan([])->scan('Foo_Bar', [$component]);

        $this->assertSame([], $this->messageBucket->getMessages());
    }

    public function testSoftRequirementKeepsExistingModuleXmlEntry()
    {
        $component = new Component('Hyva_Theme', ComponentRegistrar::MODULE, 'hyva-themes/magento2-theme-module');

        $this->getScan([new Component('Hyva_Theme')])->scan('Foo_Bar', [$component]);

        $this->assertSame([], $this->messageBucket->getMessages());
    }

    public function testReportsNeedlessModuleXmlEntry()
    {
        $this->getScan([$this->module('Magento_Catalog')])->scan('Foo_Bar', []);

        $this->assertSame(
            ['GROUP_UNNECESSARY_MODULEXML_DEP' => ['Module "Magento_Catalog" is possibly not needed in module.xml']],
            $this->getMessagesByGroup()
        );
    }

    public function testDoesNotReportModuleXmlEntryThatIsUsed()
    {
        $this->getScan([$this->module('Magento_Catalog')])->scan('Foo_Bar', [$this->module('Magento_Catalog')]);

        $this->assertSame([], $this->messageBucket->getMessages());
    }

    public function testHideNeedlessSuppressesNeedlessModuleXmlEntries()
    {
        $this->runtimeConfig->setHideNeedless(true);
        $this->getScan([$this->module('Magento_Catalog')])->scan('Foo_Bar', []);

        $this->assertSame([], $this->messageBucket->getMessages());
    }

    public function testWhitelistedModuleDoesNotStopCheckingFollowingEntries()
    {
        $moduleXmlComponents = [$this->module('Magento_Store'), $this->module('Magento_Catalog')];
        $this->getScan($moduleXmlComponents)->scan('Foo_Bar', [$this->module('Magento_Customer')]);

        $this->assertSame(
            ['Module "Magento_Catalog" is possibly not needed in module.xml'],
            $this->getMessagesByGroup()[MessageGroupLabels::GROUP_UNNECESSARY_MODULEXML_DEP] ?? []
        );
    }

    public function testIgnoredModuleXmlEntryIsNotReportedWithoutDetectedComponents()
    {
        $folder = $this->createTemporaryFolder([
            '.yireo-extension-checker.json' => '{"ignore":["Magento_Catalog"]}',
        ]);

        $this->getScan([$this->module('Magento_Catalog'), $this->module('Magento_Customer')], $folder)
            ->scan('Foo_Bar', []);

        $this->assertSame(
            ['GROUP_UNNECESSARY_MODULEXML_DEP' => ['Module "Magento_Customer" is possibly not needed in module.xml']],
            $this->getMessagesByGroup()
        );
    }

    public function testIgnoredComponentIsNotReportedAsMissing()
    {
        $folder = $this->createTemporaryFolder([
            '.yireo-extension-checker.json' => '{"ignore":["magento/module-catalog"]}',
        ]);

        $this->getScan([], $folder)->scan('Foo_Bar', [$this->module('Magento_Catalog')]);

        $this->assertSame([], $this->messageBucket->getMessages());
    }

    private function getScan(array $moduleXmlComponents, string $moduleFolder = ''): ScanModuleXmlDependencies
    {
        $moduleXmlComponentDetector = $this->createMock(ModuleXmlComponentDetector::class);
        $moduleXmlComponentDetector->method('getComponentsByModuleName')->willReturn($moduleXmlComponents);

        $componentRegistrar = $this->createMock(ComponentRegistrar::class);
        $componentRegistrar->method('getPath')->willReturn($moduleFolder ?: sys_get_temp_dir() . '/non-existing');

        return new ScanModuleXmlDependencies(
            $moduleXmlComponentDetector,
            $this->messageBucket,
            $this->runtimeConfig,
            new CheckerConfiguration($componentRegistrar)
        );
    }

    private function module(string $moduleName): Component
    {
        $packageName = 'magento/module-' . strtolower(substr($moduleName, strlen('Magento_')));
        return new Component($moduleName, ComponentRegistrar::MODULE, $packageName, '', true);
    }

    private function getMessagesByGroup(): array
    {
        $messages = [];
        foreach ($this->messageBucket->getMessages() as $message) {
            $messages[$message->getGroup()][] = $message->getMessage();
        }

        return $messages;
    }
}
