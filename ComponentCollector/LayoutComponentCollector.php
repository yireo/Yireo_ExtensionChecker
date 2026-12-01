<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\ComponentCollector;

use Magento\Framework\Filesystem\File\ReadFactory as FileReadFactory;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\PhpClass\ComponentCollector;

class LayoutComponentCollector extends AbstractComponentCollector
{
    private FileReadFactory $fileReadFactory;

    /**
     * @var string[]
     */
    private array $patterns;

    /**
     * @var string[]
     */
    private array $fileNamePatterns;

    public function __construct(
        ComponentFactory $componentFactory,
        ComponentCollector $componentCollector,
        FileReadFactory $fileReadFactory,
        array $patterns = ['/\\bhandle=["\']hyva_[A-Za-z0-9_]+["\']/' => 'Hyva_Theme'],
        array $fileNamePatterns = ['/^hyva_[A-Za-z0-9_]+\\.xml$/' => 'Hyva_Theme']
    ) {
        parent::__construct($componentFactory, $componentCollector);
        $this->fileReadFactory = $fileReadFactory;
        $this->patterns = $patterns;
        $this->fileNamePatterns = $fileNamePatterns;
    }

    /**
     * @param string $file
     * @return Component[]
     */
    public function getComponentsFromFile(string $file): array
    {
        $fileRead = $this->fileReadFactory->create($file, 'file');
        $contents = $this->stripXmlComments($fileRead->readAll());
        $contents = (string)preg_replace('#<remove\b[^>]*>#i', '', $contents);
        $components = $this->findComponentsByModuleName($contents);
        $components = array_merge($components, $this->findComponentsByPattern($contents, $this->patterns));
        $components = array_merge(
            $components,
            $this->findComponentsByPattern(basename($file), $this->fileNamePatterns)
        );
        return $components;
    }
}
