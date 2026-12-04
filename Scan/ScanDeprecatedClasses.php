<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Scan;

use ReflectionException;
use Yireo\ExtensionChecker\Exception\NoClassNameException;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\PhpClass\ClassInspector;
use Yireo\ExtensionChecker\PhpClass\ModuleCollector;

class ScanDeprecatedClasses
{
    private MessageBucket $messageBucket;
    private ClassInspector $classInspector;
    private ModuleCollector $moduleCollector;

    public function __construct(
        MessageBucket $messageBucket,
        ClassInspector $classInspector,
        ModuleCollector $moduleCollector
    ) {
        $this->messageBucket = $messageBucket;
        $this->classInspector = $classInspector;
        $this->moduleCollector = $moduleCollector;
    }

    /**
     * @param string $moduleName
     * @return void
     */
    public function scan(string $moduleName)
    {
        $checkedClassNames = [];
        foreach ($this->moduleCollector->getClassNamesFromModule($moduleName) as $className) {
            foreach (array_merge([$className], $this->getDependencies($className)) as $usedClassName) {
                if (isset($checkedClassNames[$usedClassName])) {
                    continue;
                }

                $checkedClassNames[$usedClassName] = true;
                if ($this->isDeprecated($usedClassName)) {
                    $message = 'Usage of class "' . $usedClassName . '" is deprecated';
                    $this->messageBucket->add($message, MessageGroupLabels::GROUP_PHP_DEPRECATED, '', $moduleName);
                }
            }
        }
    }

    private function getDependencies(string $className): array
    {
        try {
            return $this->classInspector->setClassName($className)->getDependencies();
        } catch (NoClassNameException|ReflectionException $exception) {
            return [];
        }
    }

    private function isDeprecated(string $className): bool
    {
        try {
            return $this->classInspector->setClassName($className)->isDeprecated();
        } catch (NoClassNameException $noClassNameException) {
            return false;
        }
    }
}
