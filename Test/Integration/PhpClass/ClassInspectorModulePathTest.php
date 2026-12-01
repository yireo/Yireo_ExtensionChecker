<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\PhpClass;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Component\ComponentRegistrar;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Yireo\ExtensionChecker\PhpClass\ClassInspector;
use Yireo\ExtensionChecker\Test\Integration\PhpClass\Fixture\ConstantReferenceFixture;
use Yireo\ExtensionChecker\Util\ModuleInfo;

class ClassInspectorModulePathTest extends TestCase
{
    private const FIXTURE_MODULE = 'Yireo_ExtensionCheckerPathFixture';
    private const FIXTURE_CLASS = 'ExtensionCheckerMismatch\Configuration\Model\GeneralConfig';

    private array $originalPaths = [];
    private string $moduleFolder = '';

    protected function setUp(): void
    {
        $this->originalPaths = $this->getRegistrarPathsProperty()->getValue();
        $this->moduleFolder = sys_get_temp_dir() . '/yireo-extensionchecker-src-' . uniqid();
        mkdir($this->moduleFolder . '/Model', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->getRegistrarPathsProperty()->setValue(null, $this->originalPaths);
        if (is_file($this->moduleFolder . '/Model/GeneralConfig.php')) {
            unlink($this->moduleFolder . '/Model/GeneralConfig.php');
        }

        @rmdir($this->moduleFolder . '/Model');
        @rmdir($this->moduleFolder);
    }

    public function testGetDependenciesIncludesClassReferencedOnlyByConstant()
    {
        $classInspector = ObjectManager::getInstance()->create(ClassInspector::class);
        $dependencies = $classInspector->setClassName(ConstantReferenceFixture::class)->getDependencies();
        $this->assertContains('Magento\Framework\App\Area', $dependencies, var_export($dependencies, true));
    }

    public function testGetComponentByClassResolvesModuleByFilePath()
    {
        if (!class_exists(self::FIXTURE_CLASS, false)) {
            $file = $this->moduleFolder . '/Model/GeneralConfig.php';
            file_put_contents(
                $file,
                "<?php declare(strict_types=1);\nnamespace ExtensionCheckerMismatch\\Configuration\\Model;\n"
                . "class GeneralConfig\n{\n    public const SECOND_SLACK_URL = 'https://example.com';\n}\n"
            );
            require_once $file;
        }

        $classFile = (string)(new \ReflectionClass(self::FIXTURE_CLASS))->getFileName();
        ComponentRegistrar::register(ComponentRegistrar::MODULE, self::FIXTURE_MODULE, dirname($classFile, 2));

        $objectManager = ObjectManager::getInstance();
        $classInspector = $objectManager->create(ClassInspector::class, [
            'moduleInfo' => $objectManager->create(ModuleInfo::class),
        ]);

        $component = $classInspector->setClassName(self::FIXTURE_CLASS)->getComponentByClass();
        $this->assertSame(self::FIXTURE_MODULE, $component->getComponentName());
        $this->assertSame(ComponentRegistrar::MODULE, $component->getComponentType());
    }

    private function getRegistrarPathsProperty(): ReflectionProperty
    {
        return new ReflectionProperty(ComponentRegistrar::class, 'paths');
    }
}
