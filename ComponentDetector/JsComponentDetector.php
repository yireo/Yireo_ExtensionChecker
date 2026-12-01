<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\ComponentDetector;

use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\ComponentCollector\JsComponentCollector;
use Yireo\ExtensionChecker\ComponentCollector\KoTemplateComponentCollector;
use Yireo\ExtensionChecker\File\FileCollectorInterface;
use Yireo\ExtensionChecker\Util\ModuleInfo;

/**
 * Detect components from a module its JS files and KnockoutJS templates
 */
class JsComponentDetector implements ComponentDetectorInterface
{
    private FileCollectorInterface $jsFileCollector;
    private FileCollectorInterface $koTemplateFileCollector;
    private ModuleInfo $moduleInfo;
    private JsComponentCollector $jsComponentCollector;
    private KoTemplateComponentCollector $koTemplateComponentCollector;

    public function __construct(
        FileCollectorInterface $jsFileCollector,
        FileCollectorInterface $koTemplateFileCollector,
        ModuleInfo $moduleInfo,
        JsComponentCollector $jsComponentCollector,
        KoTemplateComponentCollector $koTemplateComponentCollector
    ) {
        $this->jsFileCollector = $jsFileCollector;
        $this->koTemplateFileCollector = $koTemplateFileCollector;
        $this->moduleInfo = $moduleInfo;
        $this->jsComponentCollector = $jsComponentCollector;
        $this->koTemplateComponentCollector = $koTemplateComponentCollector;
    }

    /**
     * @param string $moduleName
     * @return Component[]
     */
    public function getComponentsByModuleName(string $moduleName): array
    {
        $moduleFolder = $this->moduleInfo->getModuleFolder($moduleName);
        $components = [];

        foreach ($this->jsFileCollector->getFilesFromModuleFolder($moduleFolder) as $file) {
            $components = array_merge($components, $this->jsComponentCollector->getComponentsFromFile($file));
        }

        foreach ($this->koTemplateFileCollector->getFilesFromModuleFolder($moduleFolder) as $file) {
            if (!str_contains($file, '/web/template/')) {
                continue;
            }

            $components = array_merge($components, $this->koTemplateComponentCollector->getComponentsFromFile($file));
        }

        return $components;
    }
}
