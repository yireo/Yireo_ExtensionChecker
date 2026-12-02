<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Eris\Util;

use Eris\Generators;
use Eris\TestTrait;
use Magento\Framework\Component\ComponentRegistrar;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;
use Yireo\ExtensionChecker\Util\CheckerConfiguration;

final class CheckerConfigurationTest extends TestCase
{
    use TestTrait;
    use TemporaryFolder;

    public function testIgnoreDecisionsAreIndependentOfModuleLookupOrder(): void
    {
        $catalog = new Component('Magento_Catalog', ComponentRegistrar::MODULE, 'magento/module-catalog');
        $store = new Component('Magento_Store', ComponentRegistrar::MODULE, 'magento/module-store');
        $modules = ['Vendor_Catalog', 'Vendor_Store', 'Vendor_Unconfigured'];
        $paths = [
            $this->createTemporaryFolder(['.yireo-extension-checker.json' => '{"ignore":["Magento_Catalog"]}']),
            $this->createTemporaryFolder(['.yireo-extension-checker.json' => '{"ignore":["magento/module-store"]}']),
            $this->createTemporaryFolder(),
        ];
        $map = [];
        foreach ($modules as $index => $module) {
            $map[] = [ComponentRegistrar::MODULE, $module, $paths[$index]];
        }
        $registrar = $this->createStub(ComponentRegistrar::class);
        $registrar->method('getPath')->willReturnMap($map);

        $this->forAll(Generators::seq(Generators::choose(0, 2)))->then(
            static function (array $order) use ($modules, $registrar, $catalog, $store): void {
                $configuration = new CheckerConfiguration($registrar);
                foreach (array_merge($order, [0, 1, 2, 0]) as $index) {
                    $module = $modules[$index];
                    self::assertSame($index === 0, $configuration->isComponentIgnored($module, $catalog));
                    self::assertSame($index === 1, $configuration->isComponentIgnored($module, $store));
                }
            }
        );
    }
}
