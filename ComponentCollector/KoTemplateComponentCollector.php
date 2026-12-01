<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\ComponentCollector;

use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\File\ReadFactory as FileReadFactory;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\PhpClass\ComponentCollector;

class KoTemplateComponentCollector extends AbstractComponentCollector
{
    private FileReadFactory $fileReadFactory;

    public function __construct(
        FileReadFactory $fileReadFactory,
        ComponentCollector $componentCollector,
        ComponentFactory $componentFactory
    ) {
        $this->fileReadFactory = $fileReadFactory;
        parent::__construct($componentFactory, $componentCollector);
    }

    /**
     * @param string $file
     * @return Component[]
     * @throws FileSystemException
     */
    public function getComponentsFromFile(string $file): array
    {
        $contents = $this->stripHtmlComments($this->fileReadFactory->create($file, 'file')->readAll());
        return $this->findComponentsByRequireJsModuleId($contents, true);
    }
}
