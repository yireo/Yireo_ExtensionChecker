<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\Console\Command;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Component\ComponentRegistrar;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Console\Command\ScanCommand;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Test\Integration\Behaviour\InstalledCorePackage;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;

class ScanIgnoreAndLicenseTest extends TestCase
{
    use TemporaryFolder;

    public function testFindingsRespectModuleConfigurationAndLicenseOption(): void
    {
        $plain = 'Fixture_Plain';
        $ignored = 'Fixture_Ignored';
        $catalog = InstalledCorePackage::getName('module-catalog');
        $objectManager = ObjectManager::getInstance();
        $bucket = $objectManager->get(MessageBucket::class);
        $config = $objectManager->get(RuntimeConfig::class);
        $original = clone $config;
        $paths = new ReflectionProperty(ComponentRegistrar::class, 'paths');
        $originalPaths = $paths->getValue();
        try {
            foreach ([$plain, $ignored] as $module) {
                $files = [
                    'registration.php' => "<?php declare(strict_types=1);\n",
                    'etc/module.xml' => '<config><module name="' . $module . '"/></config>',
                    'composer.json' => json_encode(['name' => 'fixture/' . strtolower($module), 'require' => []]),
                    'etc/di.xml' => '<config><preference for="Magento\Catalog\Api\ProductRepositoryInterface"'
                        . ' type="Magento\Catalog\Model\ProductRepository"/></config>',
                ];
                if ($module === $ignored) {
                    $files['.yireo-extension-checker.json'] = '{"ignore":["Magento_Catalog"]}';
                }
                ComponentRegistrar::register(ComponentRegistrar::MODULE, $module, $this->createTemporaryFolder($files));
            }

            $options = [
                '' => true,
                '--skip-license-check' => false,
                '--skip-license-check=1' => false,
                '--skip-license-check=0' => true,
            ];
            foreach ($options as $option => $expectLicense) {
                foreach ([[$plain, $ignored], [$ignored, $plain]] as $modules) {
                    $bucket->clean();
                    $input = '--format=json --module=' . implode(',', $modules) . ' ' . $option;
                    $output = new BufferedOutput();
                    $status = $objectManager->create(ScanCommand::class)->run(new StringInput($input), $output);
                    self::assertSame(1, $status, $input);
                    $rows = json_decode($output->fetch(), true, 512, JSON_THROW_ON_ERROR);
                    foreach ($modules as $module) {
                        $moduleRows = array_filter($rows, fn ($row) => $row['module'] === $module);
                        $messages = array_column($moduleRows, 'message');
                        $expected = [
                            'Module "Magento_Catalog" has no module.xml entry' => $module === $plain,
                            'No composer dependency found for "' . $catalog . '"' => $module === $plain,
                            'No composer dependency found for "magento/framework"' => true,
                            'Composer file mentions an invalid license' => $expectLicense,
                        ];
                        foreach ($expected as $finding => $present) {
                            self::assertSame($present, in_array($finding, $messages, true), "$input: $module: $finding");
                        }
                    }
                }
            }
        } finally {
            $paths->setValue(null, $originalPaths);
            $bucket->clean();
            $config->setSkipLicenseCheck($original->isSkipLicenseCheck())
                ->setHideDeprecated($original->isHideDeprecated())
                ->setHideNeedless($original->isHideNeedless())
                ->setVerbose($original->isVerbose())
                ->setOutput($original->getOutput());
        }
    }
}
