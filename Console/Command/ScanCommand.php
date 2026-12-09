<?php declare(strict_types=1);

/**
 * Yireo ExtensionChecker for Magento
 *
 * @package     Yireo_ExtensionChecker
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2018 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

namespace Yireo\ExtensionChecker\Console\Command;

use InvalidArgumentException;
use Magento\Framework\Serialize\SerializerInterface;
use ReflectionException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface as Input;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\OutputInterface as Output;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Console\OutputSanitizer;
use Yireo\ExtensionChecker\Message\Message;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\Scan\Scan;

class ScanCommand extends Command
{
    use OutputSanitizer;

    private Scan $scan;
    private SerializerInterface $serializer;
    private RuntimeConfig $runtimeConfig;
    private MessageBucket $messageBucket;

    /**
     * DeleteRuleCommand constructor.
     *
     * @param Scan $scan
     * @param SerializerInterface $serializer
     * @param RuntimeConfig $runtimeConfig
     */
    public function __construct(
        Scan $scan,
        SerializerInterface $serializer,
        RuntimeConfig $runtimeConfig,
        MessageBucket $messageBucket,
        $name = null
    ) {
        parent::__construct($name);
        $this->scan = $scan;
        $this->serializer = $serializer;
        $this->runtimeConfig = $runtimeConfig;
        $this->messageBucket = $messageBucket;
    }

    /**
     * Configure this command
     */
    protected function configure()
    {
        $this->setName('yireo_extensionchecker:scan');
        $this->setDescription('Scan a specific Magento module');

        $this->addOption(
            'path',
            null,
            InputOption::VALUE_OPTIONAL,
            'Module path'
        );

        $this->addOption(
            'module',
            null,
            InputOption::VALUE_OPTIONAL,
            'Module name'
        );

        $this->addOption(
            'hide-deprecated',
            null,
            InputOption::VALUE_OPTIONAL,
            'Hide deprecated dependency notices',
            false
        );

        $this->addOption(
            'hide-needless',
            null,
            InputOption::VALUE_OPTIONAL,
            'Hide needless dependency notices',
            false
        );

        $this->addOption(
            'format',
            null,
            InputOption::VALUE_OPTIONAL,
            'Format (`json` or the default)'
        );

        $this->addOption(
            'skip-license-check',
            null,
            InputOption::VALUE_OPTIONAL,
            'Skip composer license check',
            false
        );
    }

    /**
     * @param Input $input
     * @param Output $output
     *
     * @return int
     * @throws ReflectionException
     */
    protected function execute(Input $input, Output $output): int
    {
        $isJson = (string)$input->getOption('format') === 'json';
        $errorOutput = $output instanceof ConsoleOutputInterface
            ? $output->getErrorOutput()
            : ($isJson ? null : $output);

        try {
            $moduleName = (string)$input->getOption('module');
            $modulePath = (string)$input->getOption('path');

            if (empty($moduleName) && empty($modulePath)) {
                throw new InvalidArgumentException('Either module name or module path is required');
            }

            $this->runtimeConfig->setHideDeprecated($this->getFlag($input, 'hide-deprecated'));
            $this->runtimeConfig->setHideNeedless($this->getFlag($input, 'hide-needless'));
            $this->runtimeConfig->setVerbose(($output->getVerbosity() > Output::VERBOSITY_NORMAL));
            $this->runtimeConfig->setOutput($isJson ? $errorOutput : $output);
            $this->runtimeConfig->setSkipLicenseCheck($this->getFlag($input, 'skip-license-check'));

            $moduleNameArray = explode(',', $moduleName);
            $modulePathArray = explode(',', $modulePath);
            $count = max(count($moduleNameArray), count($modulePathArray));

            for ($key = 0; $key < $count; $key++) {
                $moduleName = trim($moduleNameArray[$key] ?? '', " \f\n\r\t\v\x00");
                $modulePath = $moduleName === '' ? trim($modulePathArray[$key] ?? '', " \f\n\r\t\v\x00") : '';
                if ($moduleName === '' && $modulePath === '') {
                    continue;
                }

                $this->scan->scan($moduleName, $modulePath);
            }

            $messages = $this->messageBucket->getMessages();
            foreach ($messages as $messageId => $message) {
                if (!$output->isVerbose() && $message->isDebug()) {
                    unset($messages[$messageId]);
                }
            }

            if ($isJson) {
                return $this->outputJson($output, $errorOutput, $messages);
            }

            return $this->outputTable($output, $messages);
        } catch (\Throwable $e) {
            $errorOutput?->writeln('<error>' . $this->escapeOutput($e->getMessage()) . '</error>');
            if ($output->isDebug()) {
                $errorOutput?->writeln($this->escapeOutput(
                    get_class($e) . ' in ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL . $e->getTraceAsString()
                ));
            }

            return 1;
        }
    }

    private function getFlag(Input $input, string $name): bool
    {
        $value = $input->getOption($name);
        if ($value === null) {
            return true;
        }

        return (bool)$value;
    }

    /**
     * @param Output $output
     * @param Output|null $errorOutput
     * @param Message[] $messages
     * @return int
     */
    private function outputJson(OutputInterface $output, ?OutputInterface $errorOutput, array $messages = []): int
    {
        $outputData = [];
        foreach ($messages as $message) {
            if ($this->isDebugMessage($message)) {
                $errorOutput?->writeln($this->escapeOutput($message->getMessage()));
                continue;
            }

            $outputData[] = $message->toArray();
        }

        $output->writeln($this->serializer->serialize($outputData), OutputInterface::OUTPUT_RAW);
        return $this->getExitCode($messages);
    }

    /**
     * @param Message[] $messages
     * @return int
     */
    private function getExitCode(array $messages): int
    {
        foreach ($messages as $message) {
            if (false === $this->isDebugMessage($message)) {
                return 1;
            }
        }

        return 0;
    }

    private function isDebugMessage(Message $message): bool
    {
        return $message->getGroup() === MessageGroupLabels::GROUP_DEBUG;
    }

    /**
     * @param Output $output
     * @param Message[] $messages
     * @return int
     */
    private function outputTable(OutputInterface $output, array $messages = []): int
    {
        if (count($messages) < 1) {
            return 0;
        }

        $table = new Table($output);
        $table->setHeaders([
            'Message',
            'Group',
            'Suggestion',
            'Module'
        ]);

        foreach ($messages as $message) {
            $table->addRow([
                $this->escapeOutput($message->getMessage()),
                $this->escapeOutput($message->getGroupLabel()),
                $this->escapeOutput($message->getSuggestion()),
                $this->escapeOutput((string)$message->getModule())
            ]);
        }

        $table->render();
        return $this->getExitCode($messages);
    }
}
