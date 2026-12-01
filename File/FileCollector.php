<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\File;

use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\ValidatorException;
use Magento\Framework\Filesystem\Directory\ReadFactory as DirectoryReadFactory;
use Symfony\Component\Finder\FinderFactory;
use Yireo\ExtensionChecker\Exception\NoFilesFoundException;

class FileCollector implements FileCollectorInterface
{
    private FinderFactory $finderFactory;
    private DirectoryReadFactory $directoryReadFactory;
    private string $fileSuffix;
    private string $fileFolder;
    private array $fileNamePatterns;
    private array $excludedFileNamePatterns;
    private array $excludedFolders;
    private int $maxFileSize;
    private bool $skipExternalFiles;

    /**
     * ClassNameCollector constructor.
     * @param FinderFactory $finderFactory
     * @param DirectoryReadFactory $directoryReadFactory
     * @param string $fileSuffix
     * @param string $fileFolder
     * @param string[] $fileNamePatterns
     * @param string[] $excludedFileNamePatterns
     * @param string[] $excludedFolders
     * @param int $maxFileSize Maximum file size in bytes, 0 for no limit
     * @param bool $skipExternalFiles Skip files that resolve outside of the search folder
     */
    public function __construct(
        FinderFactory $finderFactory,
        DirectoryReadFactory $directoryReadFactory,
        string $fileSuffix = '',
        string $fileFolder = '',
        array $fileNamePatterns = [],
        array $excludedFileNamePatterns = [],
        array $excludedFolders = ['node_modules', 'bower_components'],
        int $maxFileSize = 0,
        bool $skipExternalFiles = false
    ) {
        $this->finderFactory = $finderFactory;
        $this->directoryReadFactory = $directoryReadFactory;
        $this->fileSuffix = $fileSuffix;
        $this->fileFolder = $fileFolder;
        $this->fileNamePatterns = $fileNamePatterns;
        $this->excludedFileNamePatterns = $excludedFileNamePatterns;
        $this->excludedFolders = $excludedFolders;
        $this->maxFileSize = $maxFileSize;
        $this->skipExternalFiles = $skipExternalFiles;
    }

    /**
     * @param string $moduleFolder
     * @return array
     * @throws FileSystemException
     * @throws ValidatorException
     */
    public function getFilesFromModuleFolder(string $moduleFolder): array
    {
        $directoryRead = $this->directoryReadFactory->create($moduleFolder);
        $searchFolder = $moduleFolder.'/'.$this->fileFolder;
        if (!$directoryRead->isExist($searchFolder)) {
            return [];
        }

        $finder = $this->finderFactory->create();
        $finder->files()->in($searchFolder);

        if (!empty($this->fileNamePatterns)) {
            $finder->name($this->fileNamePatterns);
        }

        if (!empty($this->excludedFileNamePatterns)) {
            $finder->notName($this->excludedFileNamePatterns);
        }

        if (!empty($this->excludedFolders)) {
            $finder->exclude($this->excludedFolders);
        }

        if ($this->maxFileSize > 0) {
            $finder->size('<= '.$this->maxFileSize);
        }

        $realSearchFolder = rtrim((string)realpath($searchFolder), '/').'/';

        $files = [];
        foreach ($finder as $file) {
            if (!preg_match('/' . preg_quote($this->fileSuffix, '/') . '$/', $file->getRelativePathname())) {
                continue;
            }

            $realPath = $file->getRealPath();
            if ($realPath === false) {
                continue;
            }

            if ($this->skipExternalFiles && !str_starts_with($realPath, $realSearchFolder)) {
                continue;
            }

            $files[] = $realPath;
        }

        return $files;
    }
}
