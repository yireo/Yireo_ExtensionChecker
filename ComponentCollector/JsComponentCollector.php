<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\ComponentCollector;

use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\File\ReadFactory as FileReadFactory;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\PhpClass\ComponentCollector;

class JsComponentCollector extends AbstractComponentCollector
{
    private const REQUIREJS_CONFIG_FILE = 'requirejs-config.js';

    private FileReadFactory $fileReadFactory;
    private array $aliases;

    /**
     * @param FileReadFactory $fileReadFactory
     * @param ComponentCollector $componentCollector
     * @param ComponentFactory $componentFactory
     * @param array<string, string> $aliases RequireJS aliases mapped to the module name defining them
     */
    public function __construct(
        FileReadFactory $fileReadFactory,
        ComponentCollector $componentCollector,
        ComponentFactory $componentFactory,
        array $aliases = []
    ) {
        $this->fileReadFactory = $fileReadFactory;
        $this->aliases = $aliases;
        parent::__construct($componentFactory, $componentCollector);
    }

    /**
     * @param string $file
     * @return Component[]
     * @throws FileSystemException
     */
    public function getComponentsFromFile(string $file): array
    {
        $contents = $this->fileReadFactory->create($file, 'file')->readAll();
        $contents = $this->stripComments($contents);
        $hardRequirement = basename($file) !== self::REQUIREJS_CONFIG_FILE;

        return array_merge(
            $this->findComponentsByRequireJsModuleId($contents, $hardRequirement),
            $this->findComponentsByAlias($contents, $hardRequirement)
        );
    }

    private function stripComments(string $contents): string
    {
        $contents = (string)preg_replace('#/\*.*?\*/#s', '', $contents);
        return (string)preg_replace('#(^|[^:\'"\\\\])//[^\n]*#', '$1', $contents);
    }

    /**
     * @param string $contents
     * @param bool $hardRequirement
     * @return Component[]
     */
    private function findComponentsByAlias(string $contents, bool $hardRequirement): array
    {
        $components = [];
        foreach ($this->aliases as $alias => $moduleName) {
            if (preg_match('/[\'"]' . preg_quote((string)$alias, '/') . '[\'"]/', $contents)) {
                $components[] = $this->componentFactory->createByModuleName($moduleName, $hardRequirement);
            }
        }

        return $components;
    }
}
