<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\ComponentCollector;

use Magento\Framework\App\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\ComponentCollector\LayoutComponentCollector;
use Yireo\ExtensionChecker\ComponentCollector\TemplateComponentCollector;
use Yireo\ExtensionChecker\PhpClass\ComponentCollector;
use Yireo\ExtensionChecker\Test\Unit\Behaviour\TemporaryFolder;

class HyvaComponentCollectorTest extends TestCase
{
    use TemporaryFolder;

    protected function tearDown(): void
    {
        $this->removeTemporaryFolders();
        parent::tearDown();
    }

    public function testTemplateWithHyvaConstructsReportsSoftHyvaThemeRequirement()
    {
        $folder = $this->createTemporaryFolder([
            'modal.phtml' => '<div x-data="{...hyva.modal(), open: false}"></div><?php $hyvaCsp->registerInlineScript() ?>',
        ]);

        $collector = $this->createCollector(TemplateComponentCollector::class);
        $components = $collector->getComponentsFromFile($folder . '/modal.phtml');

        $this->assertSame(['Hyva_Theme' => false], $this->getHardRequirementsByName($components));
    }

    public function testLayoutWithHyvaHandleOrFileNameReportsSoftHyvaThemeRequirement()
    {
        $folder = $this->createTemporaryFolder([
            'default.xml' => '<page><update handle="hyva_form_validation"/></page>',
            'hyva_catalog_product_view.xml' => '<page><body/></page>',
        ]);

        $collector = $this->createCollector(LayoutComponentCollector::class);

        foreach (['default.xml', 'hyva_catalog_product_view.xml'] as $file) {
            $components = $collector->getComponentsFromFile($folder . '/' . $file);
            $this->assertSame(['Hyva_Theme' => false], $this->getHardRequirementsByName($components), $file);
        }
    }

    public function testUnresolvableHyvaClassIsMappedToHyvaTheme()
    {
        $collector = $this->createCollector(ComponentCollector::class);
        $components = $collector->getComponentsByClasses(['Hyva\Theme\ViewModel\DoesNotExistForExtensionChecker']);

        $this->assertSame(['Hyva_Theme' => true], $this->getHardRequirementsByName($components));
    }

    private function createCollector(string $className): object
    {
        $objectManager = ObjectManager::getInstance();
        return $objectManager->create($className, [
            'componentFactory' => $objectManager->create(ComponentFactory::class),
        ]);
    }

    /**
     * @param Component[] $components
     * @return array<string, bool>
     */
    private function getHardRequirementsByName(array $components): array
    {
        $result = [];
        foreach ($components as $component) {
            $result[$component->getComponentName()] = $component->isHardRequirement();
        }

        return $result;
    }
}
