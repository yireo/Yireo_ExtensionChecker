<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\ComponentCollector;

use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\NotFoundException;
use Magento\Framework\Filesystem\File\ReadFactory as FileReadFactory;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Component\ComponentFactory;
use Yireo\ExtensionChecker\PhpClass\ComponentCollector;

class TemplateComponentCollector extends AbstractComponentCollector
{
    private FileReadFactory $fileReadFactory;

    /**
     * @var string[]
     */
    private array $patterns;

    public function __construct(
        FileReadFactory $fileReadFactory,
        ComponentCollector $componentCollector,
        ComponentFactory $componentFactory,
        array $patterns = [
            '/\\bhyva\\.[a-z][A-Za-z]*\\s*\\(/' => 'Hyva_Theme',
            '$viewModels->require' => 'Hyva_Theme',
            '$hyvaCsp' => 'Hyva_Theme',
        ]
    ) {
        $this->fileReadFactory = $fileReadFactory;
        $this->patterns = $patterns;
        parent::__construct($componentFactory, $componentCollector);
    }

    /**
     * @param string $file
     * @return Component[]
     * @throws FileSystemException
     * @throws NotFoundException
     */
    public function getComponentsFromFile(string $file): array
    {
        $fileRead = $this->fileReadFactory->create($file, 'file');
        $contents = $this->stripHtmlComments($this->stripPhpComments($fileRead->readAll()));
        $components = $this->findComponentsByModuleName($contents, true);
        $components = array_merge($components, $this->findComponentsByClassName($contents, true));
        $components = array_merge($components, $this->findComponentsByPattern($contents, $this->patterns));
        return $components;
    }

    private function stripPhpComments(string $contents): string
    {
        $stripped = '';
        foreach (token_get_all($contents) as $token) {
            if (is_array($token) && $token[0] === T_COMMENT) {
                continue;
            }

            $stripped .= is_array($token) ? $token[1] : $token;
        }

        return $stripped;
    }
}
