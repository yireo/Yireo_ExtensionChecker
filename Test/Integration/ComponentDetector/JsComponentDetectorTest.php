<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\ComponentDetector;

use Magento\Framework\App\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\ComponentDetector\ComponentDetectorList;
use Yireo\ExtensionChecker\ComponentDetector\JsComponentDetector;
use Yireo\ExtensionChecker\Message\MessageBucket;

class JsComponentDetectorTest extends TestCase
{
    protected function tearDown(): void
    {
        ObjectManager::getInstance()->get(MessageBucket::class)->clean();
        parent::tearDown();
    }

    public function testFindsModulesInJsFilesAndKoTemplates()
    {
        $components = ObjectManager::getInstance()->get(JsComponentDetector::class)
            ->getComponentsByModuleName('Magento_Checkout');
        $hardRequirements = $this->getHardRequirementsByName($components);

        $this->assertTrue($hardRequirements['Magento_Customer'] ?? false, 'Magento_Checkout JS uses Magento_Customer/js');
        $this->assertTrue($hardRequirements['Magento_Ui'] ?? false, 'Magento_Checkout JS uses uiComponent');
        $this->assertArrayNotHasKey('jquery', $hardRequirements);
    }

    public function testJsComponentsAreMergedIntoComponentDetectorList()
    {
        $components = ObjectManager::getInstance()->get(ComponentDetectorList::class)
            ->getComponentsByModuleName('Magento_Checkout');
        $names = array_map(fn (Component $component) => $component->getComponentName(), $components);

        $this->assertContains('Magento_Ui', $names);
        $this->assertNotContains('Magento_Checkout', $names);
        $this->assertSame(count($names), count(array_unique($names)), var_export(array_count_values($names), true));
    }

    /**
     * @param Component[] $components
     * @return array<string, bool>
     */
    private function getHardRequirementsByName(array $components): array
    {
        $result = [];
        foreach ($components as $component) {
            $result[$component->getComponentName()] = ($result[$component->getComponentName()] ?? false)
                || $component->isHardRequirement();
        }

        return $result;
    }
}
