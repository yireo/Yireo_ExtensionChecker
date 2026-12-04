<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Component;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\NotFoundException;
use Magento\Framework\ObjectManagerInterface;
use RuntimeException;
use Yireo\ExtensionChecker\Composer\ComposerFileProvider;
use Yireo\ExtensionChecker\Composer\ComposerProvider;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Message\MessageBucket;

class ComponentFactory
{
    private ObjectManagerInterface $objectManager;
    private ComposerFileProvider $composerFileProvider;
    private ComposerProvider $composerProvider;
    private MessageBucket $messageBucket;
    private RuntimeConfig $runtimeConfig;
    private array $knownPackageNames;

    /**
     * @var Component[]
     */
    private array $components = [];

    /**
     * @param ObjectManagerInterface $objectManager
     * @param ComposerFileProvider $composerFileProvider
     * @param ComposerProvider $composerProvider
     * @param MessageBucket $messageBucket
     * @param RuntimeConfig $runtimeConfig
     * @param string[] $knownPackageNames
     */
    public function __construct(
        ObjectManagerInterface $objectManager,
        ComposerFileProvider $composerFileProvider,
        ComposerProvider $composerProvider,
        MessageBucket $messageBucket,
        RuntimeConfig $runtimeConfig,
        array $knownPackageNames = []
    ) {
        $this->objectManager = $objectManager;
        $this->composerFileProvider = $composerFileProvider;
        $this->composerProvider = $composerProvider;
        $this->messageBucket = $messageBucket;
        $this->runtimeConfig = $runtimeConfig;
        $this->knownPackageNames = $knownPackageNames;
    }

    /**
     * @param string $moduleName
     * @return Component
     */
    public function createByModuleName(string $moduleName, bool $hardRequirement = false): Component
    {
        if (isset($this->components[$moduleName])) {
            $component = $this->components[$moduleName];
            if ($hardRequirement === false || $component->isHardRequirement()) {
                return $component;
            }

            $this->components[$moduleName] = $this->createComponent(
                $moduleName,
                $component->getPackageName(),
                $component->getPackageVersion(),
                true
            );

            return $this->components[$moduleName];
        }

        try {
            $this->runtimeConfig->debugMessage('Component by module name: '.$moduleName);
            $composerFile = $this->composerFileProvider->getComposerFileByModuleName($moduleName);
            $packageName = $composerFile->getName();
        } catch (FileSystemException|NotFoundException|RuntimeException $e) {
            $packageName = (string)($this->knownPackageNames[$moduleName] ?? '');
            $this->messageBucket->debug($e->getMessage());
        }

        $packageVersion = $this->composerProvider->getVersionByComposerName($packageName);

        $this->components[$moduleName] = $this->createComponent(
            $moduleName,
            $packageName,
            $packageVersion,
            $hardRequirement
        );

        return $this->components[$moduleName];
    }

    private function createComponent(
        string $moduleName,
        string $packageName,
        string $packageVersion,
        bool $hardRequirement
    ): Component {
        return $this->objectManager->create(Component::class, [
            'componentName' => $moduleName,
            'componentType' => ComponentRegistrar::MODULE,
            'packageName' => $packageName,
            'packageVersion' => $packageVersion,
            'hardRequirement' => $hardRequirement
        ]);
    }

    /**
     * @param string $libraryName
     * @param string|null $packageVersion
     * @return Component
     */
    public function createByLibraryName(string $libraryName, ?string $packageVersion = null, bool $hardRequirement = false): Component
    {
        if (empty($packageVersion)) {
            $packageVersion = $this->composerProvider->getVersionByComposerName($libraryName);
        }

        return $this->objectManager->create(Component::class, [
            'componentName' => $libraryName,
            'componentType' => ComponentRegistrar::LIBRARY,
            'packageName' => $libraryName,
            'packageVersion' => $packageVersion,
            'hardRequirement' => $hardRequirement
        ]);
    }
}
