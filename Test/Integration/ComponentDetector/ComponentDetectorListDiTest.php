<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\ComponentDetector;

use Magento\Framework\App\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\ComponentDetector\ComponentDetectorList;
use Yireo\ExtensionChecker\ComponentDetector\GuessComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\JsComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\LayoutComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\PhpClassComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\PhpFileComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\TemplateComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\XmlComponentDetector;
use Yireo\ExtensionChecker\Message\MessageBucket;

class ComponentDetectorListDiTest extends TestCase
{
    protected function tearDown(): void
    {
        ObjectManager::getInstance()->get(MessageBucket::class)->clean();
        parent::tearDown();
    }

    public function testDetectorsAreConfiguredInOrder()
    {
        $detectors = ObjectManager::getInstance()->get(ComponentDetectorList::class)->getComponentDetectors();

        $this->assertSame(['php_class', 'php_file', 'layout', 'template', 'xml', 'js', 'guess'], array_keys($detectors));
        $this->assertSame([
            PhpClassComponentDetector::class,
            PhpFileComponentDetector::class,
            LayoutComponentDetector::class,
            TemplateComponentDetector::class,
            XmlComponentDetector::class,
            JsComponentDetector::class,
            GuessComponentDetector::class,
        ], array_values(array_map(fn (object $detector) => get_class($detector), $detectors)));
    }

    public function testComponentsExcludeModuleItselfAndSoftDuplicates()
    {
        $components = ObjectManager::getInstance()->get(ComponentDetectorList::class)
            ->getComponentsByModuleName('Magento_Catalog');
        $names = array_map(fn (Component $component) => $component->getComponentName(), $components);

        $this->assertNotEmpty($components);
        $this->assertNotContains('Magento_Catalog', $names);
        $this->assertContains('Magento_Eav', $names);
        $this->assertSame(count($names), count(array_unique($names)), var_export(array_count_values($names), true));
    }
}
