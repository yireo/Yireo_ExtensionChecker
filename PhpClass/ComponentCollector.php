<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\PhpClass;

use ReflectionException;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\Exception\ComponentNotFoundException;
use Yireo\ExtensionChecker\Exception\NoClassNameException;
use Yireo\ExtensionChecker\Message\MessageBucket;

class ComponentCollector
{
    private ClassInspector $classInspector;
    private MessageBucket $messageBucket;
    private ComponentFactory $componentFactory;

    /**
     * @var string[]
     */
    private array $namespaceModules;

    /**
     * @param ClassInspector $classInspector
     * @param MessageBucket $messageBucket
     * @param ComponentFactory $componentFactory
     * @param string[] $namespaceModules
     */
    public function __construct(
        ClassInspector $classInspector,
        MessageBucket $messageBucket,
        ComponentFactory $componentFactory,
        array $namespaceModules = ['Hyva\\Theme\\' => 'Hyva_Theme']
    ) {
        $this->classInspector = $classInspector;
        $this->messageBucket = $messageBucket;
        $this->componentFactory = $componentFactory;
        $this->namespaceModules = $namespaceModules;
    }

    /**
     * @param array $classNames
     * @return Component[]
     */
    public function getComponentsByClasses(array $classNames): array
    {
        $components = [];
        foreach ($classNames as $className) {
            $this->messageBucket->debug('Found class "' . $className . '"');

            try {
                $component = $this->classInspector->setClassName($className)->getComponentByClass();
            } catch (ReflectionException|ComponentNotFoundException|NoClassNameException $e) {
                $this->messageBucket->debug($e->getMessage());
                $component = $this->getComponentByNamespace($className);
                if ($component === null) {
                    continue;
                }
            }

            $this->messageBucket->debug('Found component "' . $component->getComponentName() . '" for class "'.$className.'"');
            $components[] = $component;
        }

        return $components;
    }

    private function getComponentByNamespace(string $className): ?Component
    {
        $className = ltrim($className, '\\');
        foreach ($this->namespaceModules as $namespace => $moduleName) {
            if (str_starts_with($className, (string)$namespace)) {
                return $this->componentFactory->createByModuleName($moduleName, true);
            }
        }

        return null;
    }
}
