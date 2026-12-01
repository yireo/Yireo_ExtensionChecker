<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\Scan;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Component\ComponentRegistrar;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\ComponentDetector\ModuleXmlComponentDetector;
use Yireo\ExtensionChecker\Composer\ComposerFileProvider;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Message\Message;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\Scan\ScanModuleXmlDependencies;
use Yireo\ExtensionChecker\Util\CheckerConfiguration;
use Yireo\ExtensionChecker\Util\ModuleInfo;
use Yireo\ExtensionChecker\Util\OtherModuleInfo;

class ScanModuleXmlMagentoFrameworkTest extends TestCase
{
    private const MODULE_NAME = 'Yireo_ExtensionCheckerIssue65';

    private string $folder = '';
    private ?ComponentRegistrar $componentRegistrar = null;

    public function testMagentoFrameworkInSequenceDoesNotThrow()
    {
        $components = $this->getModuleXmlComponentDetector()->getComponentsByModuleName(self::MODULE_NAME);
        $componentsByName = [];
        foreach ($components as $component) {
            $componentsByName[$component->getComponentName()] = $component;
        }

        $this->assertArrayHasKey('Magento_Framework', $componentsByName);
        $this->assertSame('', $componentsByName['Magento_Framework']->getPackageName());
        $this->assertArrayHasKey('Magento_Store', $componentsByName);
    }

    public function testMagentoFrameworkInSequenceIsHiddenWithHideNeedless()
    {
        $this->assertSame([], $this->getNeedlessModules(true));
    }

    public function testMagentoFrameworkInSequenceIsReportedAsNeedless()
    {
        $needlessModules = $this->getNeedlessModules(false);
        $this->assertCount(1, array_filter(
            $needlessModules,
            fn (string $message) => str_contains($message, '"Magento_Framework"')
        ));
    }

    private function getNeedlessModules(bool $hideNeedless): array
    {
        $objectManager = ObjectManager::getInstance();
        $messageBucket = $objectManager->get(MessageBucket::class);
        $messageBucket->clean();

        $runtimeConfig = new RuntimeConfig();
        $runtimeConfig->setHideNeedless($hideNeedless);

        $scan = $objectManager->create(ScanModuleXmlDependencies::class, [
            'moduleXmlComponentDetector' => $this->getModuleXmlComponentDetector(),
            'runtimeConfig' => $runtimeConfig,
            'checkerConfiguration' => new CheckerConfiguration($this->getComponentRegistrar()),
        ]);

        $scan->scan(self::MODULE_NAME, []);

        $messages = array_filter(
            $messageBucket->getMessages(),
            fn (Message $message) => $message->getGroup() === MessageGroupLabels::GROUP_UNNECESSARY_MODULEXML_DEP
        );
        $messageBucket->clean();

        return array_values(array_map(fn (Message $message) => $message->getMessage(), $messages));
    }

    private function getModuleXmlComponentDetector(): ModuleXmlComponentDetector
    {
        $objectManager = ObjectManager::getInstance();
        $componentRegistrar = $this->getComponentRegistrar();

        $otherModuleInfo = $objectManager->create(OtherModuleInfo::class, [
            'componentRegistrar' => $componentRegistrar,
        ]);

        $moduleInfo = $objectManager->create(ModuleInfo::class, [
            'componentRegistrar' => $componentRegistrar,
            'otherModuleInfo' => $otherModuleInfo,
        ]);

        $componentFactory = $objectManager->create(ComponentFactory::class, [
            'composerFileProvider' => $objectManager->create(ComposerFileProvider::class, [
                'moduleInfo' => $moduleInfo,
            ]),
        ]);

        return $objectManager->create(ModuleXmlComponentDetector::class, [
            'moduleInfo' => $moduleInfo,
            'componentFactory' => $componentFactory,
        ]);
    }

    private function getComponentRegistrar(): ComponentRegistrar
    {
        if ($this->componentRegistrar instanceof ComponentRegistrar) {
            return $this->componentRegistrar;
        }

        $modulePath = $this->createModuleFolder();
        $realComponentRegistrar = new ComponentRegistrar();
        $componentRegistrar = $this->createMock(ComponentRegistrar::class);
        $componentRegistrar->method('getPath')->willReturnCallback(
            function (string $type, string $componentName) use ($modulePath, $realComponentRegistrar) {
                if ($type === ComponentRegistrar::MODULE && $componentName === self::MODULE_NAME) {
                    return $modulePath;
                }

                return $realComponentRegistrar->getPath($type, $componentName);
            }
        );

        $this->componentRegistrar = $componentRegistrar;
        return $componentRegistrar;
    }

    private function createModuleFolder(): string
    {
        $this->folder = sys_get_temp_dir() . '/yireo-extensionchecker-' . uniqid('', true);
        mkdir($this->folder . '/etc', 0777, true);

        $moduleXml = <<<XML
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="urn:magento:framework:Module/etc/module.xsd">
    <module name="Yireo_ExtensionCheckerIssue65">
        <sequence>
            <module name="Magento_Framework"/>
            <module name="Magento_Store"/>
        </sequence>
    </module>
</config>
XML;
        file_put_contents($this->folder . '/etc/module.xml', $moduleXml);
        file_put_contents($this->folder . '/registration.php', '<?php');

        return $this->folder;
    }

    protected function tearDown(): void
    {
        if ($this->folder !== '' && is_dir($this->folder)) {
            unlink($this->folder . '/etc/module.xml');
            unlink($this->folder . '/registration.php');
            rmdir($this->folder . '/etc');
            rmdir($this->folder);
        }

        $this->folder = '';
        $this->componentRegistrar = null;

        parent::tearDown();
    }
}
