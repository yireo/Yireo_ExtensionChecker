<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Scan;

use Composer\Semver\Semver;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\NotFoundException;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Composer\ComposerFileProvider;
use Yireo\ExtensionChecker\Composer\ComposerProvider;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\Util\CheckerConfiguration;

class ScanComposerRequirements
{
    private ComposerFileProvider $composerFileProvider;
    private MessageBucket $messageBucket;
    private ComposerProvider $composerProvider;
    private RuntimeConfig $runtimeConfig;
    private CheckerConfiguration $checkerConfiguration;

    public function __construct(
        ComposerFileProvider $composerFileProvider,
        MessageBucket $messageBucket,
        ComposerProvider $composerProvider,
        RuntimeConfig $runtimeConfig,
        CheckerConfiguration $checkerConfiguration
    ) {
        $this->composerFileProvider = $composerFileProvider;
        $this->messageBucket = $messageBucket;
        $this->composerProvider = $composerProvider;
        $this->runtimeConfig = $runtimeConfig;
        $this->checkerConfiguration = $checkerConfiguration;
    }

    /**
     * @param string $moduleName
     * @param Component[] $components
     * @return void
     * @throws FileSystemException
     * @throws NotFoundException
     */
    public function scan(string $moduleName, array $components)
    {
        $composerFile = $this->composerFileProvider->getComposerFileByModuleName($moduleName);
        $requirements = $composerFile->getRequirements();

        foreach ($components as $component) {
            $this->scanComponentWithComposerRequirements($component, $requirements, $moduleName);
        }

        foreach ($requirements as $requirement => $requirementVersion) {
            $this->scanComposerRequirementWithComponents($moduleName, $requirement, $requirementVersion, $components);
        }
    }

    /**
     * @param Component $component
     * @param array $requirements
     * @param string $moduleName
     * @return void
     */
    private function scanComponentWithComposerRequirements(
        Component $component,
        array $requirements,
        string $moduleName
    ) {
        if ($component->isSoftRequirement()) {
            return;
        }

        if (array_key_exists($component->getPackageName(), $requirements)) {
            return;
        }

        $alternativePackageName = $this->getAlternativePackageName($component->getPackageName());
        if ($alternativePackageName && array_key_exists($alternativePackageName, $requirements)) {
            return;
        }

        if ($this->checkerConfiguration->isComponentIgnored($moduleName, $component)) {
            return;
        }

        if ($component->getPackageName() == 'symfony/console') {
            return;
        }

        $packageName = !empty($component->getPackageName()) ? $component->getPackageName(
        ) : $component->getComponentName();

        $version = $component->getPackageVersion();
        $message = 'No composer dependency found for "'.$packageName.'"';
        if ($component->isDevRequirement()) {
            $message .= ' (require-dev)';
        }
        $suggestion = $version !== '' ? sprintf('Current version is %s. ', $version) : 'Current version is unknown. ';
        $suggestion .= $this->getVersionSuggestion($packageName, $version);

        $this->messageBucket->add(
            $message,
            MessageGroupLabels::GROUP_MISSING_COMPOSER_DEP,
            $suggestion,
            $moduleName
        );
    }

    /**
     * @param string $moduleName
     * @param string $requirement
     * @param string $requirementVersion
     * @param Component[] $components
     * @return void
     */
    private function scanComposerRequirementWithComponents(
        string $moduleName,
        string $requirement,
        string $requirementVersion,
        array $components
    ) {
        $this->checkIfRequirementIsNeeded($moduleName, $requirement, $components);
        $this->checkIfComposerRequirementUsesWildCard($moduleName, $requirement, $requirementVersion);
        $this->checkPhpVersion($moduleName, $requirement, $requirementVersion);
    }

    /**
     * @param string $moduleName
     * @param string $requirement
     * @param array $components
     * @return void
     */
    private function checkIfRequirementIsNeeded(
        string $moduleName,
        string $requirement,
        array $components
    ) {
        if ($this->runtimeConfig->isHideNeedless()) {
            return;
        }

        if ($this->checkerConfiguration->isIgnored($moduleName, $requirement)) {
            return;
        }

        if ($this->isComposerDependencyNeeded($requirement, $components)) {
            return;
        }

        if ($this->runtimeConfig->isComposerPackageWhitelisted($requirement)) {
            return;
        }

        $message = 'Composer requirement "'.$requirement.'" possibly not needed';
        $this->messageBucket->add($message, MessageGroupLabels::GROUP_UNNECESSARY_COMPOSER_DEP, '', $moduleName);
    }

    /**
     * @param string $moduleName
     * @param string $requirement
     * @param string $requirementVersion
     * @return void
     */
    private function checkIfComposerRequirementUsesWildCard(
        string $moduleName,
        string $requirement,
        string $requirementVersion
    ) {
        if (preg_match('/^ext-/', $requirement)) {
            return;
        }

        if ($requirementVersion !== '*') {
            return;
        }

        $version = $this->composerProvider->getVersionByComposerName($requirement);
        $message = 'Composer requirement "'.$requirement.'" set to wildcard version';
        $suggestion = 'Current version is set to *. ';
        $suggestion .= $this->getVersionSuggestion($requirement, $version);

        $this->messageBucket->add(
            $message,
            MessageGroupLabels::GROUP_WILDCARD_VERSION,
            $suggestion,
            $moduleName
        );
    }

    /**
     * @param string $moduleName
     * @param string $requirement
     * @param string $requirementVersion
     * @return void
     */
    private function checkPhpVersion(
        string $moduleName,
        string $requirement,
        string $requirementVersion
    ) {
        if ($requirement !== 'php') {
            return;
        }

        $currentVersion = phpversion();
        if (Semver::satisfies($currentVersion, $requirementVersion)) {
            return;
        }

        $message = 'Required PHP version "'.$requirementVersion.'" does not match your current PHP version '.$currentVersion;
        $this->messageBucket->add(
            $message,
            MessageGroupLabels::GROUP_UNMET_REQUIREMENT,
            '',
            $moduleName
        );
    }

    /**
     * @param string $dependency
     * @param Component[] $components
     * @return bool
     */
    private function isComposerDependencyNeeded(string $dependency, array $components): bool
    {
        $alternativeDependency = $this->getAlternativePackageName($dependency);
        foreach ($components as $component) {
            if ($component->getPackageName() === $dependency) {
                return true;
            }

            if ($alternativeDependency && $component->getPackageName() === $alternativeDependency) {
                return true;
            }
        }

        $validDependencies = [
            'php',
            'magento/magento-composer-installer',
            'phpstan/phpstan',
            'bitexpert/phpstan-magento',
            'giorgiosironi/eris',
            'yireo/magento2-integration-test-helper',
        ];

        if (\in_array($dependency, $validDependencies)) {
            return true;
        }

        if (in_array($dependency, ['magento/framework', 'mage-os/framework'])) {
            return true;
        }

        if (str_starts_with($dependency, 'ext-')) {
            return true;
        }

        if (str_contains($dependency, 'functional-tests')) {
            return true;
        }

        return false;
    }

    /**
     * Map a package between the Magento and Mage-OS vendor namespaces
     *
     * @param string $packageName
     * @return string|null
     */
    private function getAlternativePackageName(string $packageName): ?string
    {
        if (str_starts_with($packageName, 'magento/')) {
            return 'mage-os/' . substr($packageName, strlen('magento/'));
        }

        if (str_starts_with($packageName, 'mage-os/')) {
            return 'magento/' . substr($packageName, strlen('mage-os/'));
        }

        return null;
    }

    private function getVersionSuggestion(string $packageName, string $version): string
    {
        if (false === $this->composerProvider->shouldSuggestVersion($packageName)) {
            return '';
        }

        $suggestedVersion = $this->composerProvider->getSuggestedVersion($version);
        if ($suggestedVersion === '') {
            return '';
        }

        return sprintf('Perhaps use %s?', $suggestedVersion);
    }
}
