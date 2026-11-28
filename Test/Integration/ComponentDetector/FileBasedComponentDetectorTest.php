<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\ComponentDetector;

use Magento\Framework\App\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\ComponentDetector\GuessComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\TemplateComponentDetector;
use Yireo\ExtensionChecker\ComponentDetector\XmlComponentDetector;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Test\Integration\Behaviour\AssertContainsByComponentName;

class FileBasedComponentDetectorTest extends TestCase
{
    use AssertContainsByComponentName;

    protected function tearDown(): void
    {
        ObjectManager::getInstance()->get(MessageBucket::class)->clean();
        parent::tearDown();
    }

    public function testTemplateDetectorFindsHardRequirementsInTemplates()
    {
        $detector = ObjectManager::getInstance()->get(TemplateComponentDetector::class);
        $components = $detector->getComponentsByModuleName('Magento_Catalog');

        $this->assertNotEmpty($components);
        $this->assertContainsByComponentName('Magento_Catalog', $components);
        foreach ($components as $component) {
            $this->assertTrue($component->isHardRequirement(), $component->getComponentName());
        }
    }

    public function testXmlDetectorFindsComponentsInEtcFolder()
    {
        $detector = ObjectManager::getInstance()->get(XmlComponentDetector::class);
        $components = $detector->getComponentsByModuleName('Magento_Catalog');

        $this->assertContainsByComponentName('Magento_Eav', $components, 'Magento_Catalog di.xml refers to Magento\Eav');
        $this->assertContainsByComponentName('Magento_Backend', $components, 'Magento_Catalog acl.xml refers to Magento_Backend');
    }

    public function testGuessDetectorUsesFolderStructure()
    {
        $detector = ObjectManager::getInstance()->get(GuessComponentDetector::class);
        $components = $detector->getComponentsByModuleName('Magento_Catalog');
        $names = array_map(fn (Component $component) => $component->getComponentName(), $components);

        $this->assertSame('library', $components[0]->getComponentType());
        $this->assertContains('Magento_Store', $names, 'Magento_Catalog has a Block folder and db_schema.xml');
        $this->assertContains('Magento_Backend', $names, 'Magento_Catalog has an etc/adminhtml folder');
        $this->assertNotContains('Magento_GraphQl', $names, 'Magento_Catalog has no GraphQL schema');
    }

    public function testGuessDetectorReportsUnknownModule()
    {
        $objectManager = ObjectManager::getInstance();
        $messageBucket = $objectManager->get(MessageBucket::class);
        $messageBucket->clean();

        $components = $objectManager->get(GuessComponentDetector::class)->getComponentsByModuleName('Foo_Unknown');

        $this->assertCount(1, $components);
        $this->assertSame('GROUP_EXCEPTION', $messageBucket->getMessages()[0]->getGroup());
    }
}
