<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\ComponentCollector;

use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\PhpClass\ComponentCollector;

class AbstractComponentCollector
{
    protected ComponentFactory $componentFactory;
    private ComponentCollector $componentCollector;

    /**
     * @param ComponentFactory $componentFactory
     */
    public function __construct(
        ComponentFactory $componentFactory,
        ComponentCollector $componentCollector
    ) {
        $this->componentFactory = $componentFactory;
        $this->componentCollector = $componentCollector;
    }

    protected function stripXmlComments(string $contents): string
    {
        return preg_replace('/<!--.*?-->/s', '', $contents) ?? $contents;
    }

    protected function stripHtmlComments(string $contents): string
    {
        return preg_replace('/<!--(?!\s*\/?ko\b).*?-->/s', '', $contents) ?? $contents;
    }

    /**
     * @param string $content
     * @param bool $hardRequirement
     * @return Component[]
     */
    protected function findComponentsByModuleName(string $content, bool $hardRequirement = false): array
    {
        if (!preg_match_all('/([A-Za-z0-9]+)_([A-Za-z0-9]+)::/', $content, $matches)) {
            return [];
        }

        $components = [];
        foreach ($matches[0] as $matchIndex => $match) {
            $moduleName = $matches[1][$matchIndex] . '_' . $matches[2][$matchIndex];
            $components[] = $this->componentFactory->createByModuleName($moduleName, $hardRequirement);
        }

        return $components;
    }

    /**
     * @param string $content
     * @param bool $hardRequirement
     * @return Component[]
     */
    protected function findComponentsByRequireJsModuleId(string $content, bool $hardRequirement = false): array
    {
        if (!preg_match_all('#[\'"]([A-Z][A-Za-z0-9]*_[A-Za-z0-9]+)/#', $content, $matches)) {
            return [];
        }

        $components = [];
        foreach (array_unique($matches[1]) as $moduleName) {
            $components[] = $this->componentFactory->createByModuleName($moduleName, $hardRequirement);
        }

        return $components;
    }

    protected function findComponentsByClassName(string $content, bool $hardRequirement = false): array
    {
        if (!preg_match_all('#([\\\]?)([A-Z]{1})([A-Za-z0-9\\\]+)#', $content, $matches)) {
            return [];
        }

        $classNames = [];
        foreach ($matches[0] as $matchIndex => $match) {
            if (false === strstr($match, '\\')) {
                continue;
            }

            if (preg_match('/(.*)Factory$/', $match, $factoryMatch)) {
                $classNames[] = $factoryMatch[1];
            }

            $classNames[] = $match;
        }

        $components = $this->componentCollector->getComponentsByClasses($classNames);


        return $components;
    }

    /**
     * @param string $contents
     * @param array $patterns
     * @param bool $hardRequirement
     * @return Component[]
     */
    protected function findComponentsByPattern(string $contents, array $patterns, bool $hardRequirement = false): array
    {
        $components = [];
        foreach ($patterns as $search => $moduleName) {
            if (isset($components[$moduleName]) || !$this->matchesPattern($contents, (string)$search)) {
                continue;
            }

            $components[$moduleName] = $this->componentFactory->createByModuleName($moduleName, $hardRequirement);
        }

        return array_values($components);
    }

    private function matchesPattern(string $contents, string $search): bool
    {
        if (str_starts_with($search, '/')) {
            return preg_match($search, $contents) === 1;
        }

        return str_contains($contents, $search);
    }
}
