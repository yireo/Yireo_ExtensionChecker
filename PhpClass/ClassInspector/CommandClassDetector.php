<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\PhpClass\ClassInspector;

use Magento\Framework\Console\CommandListInterface;
use Throwable;

class CommandClassDetector implements ClassDetectorInterface
{
    private CommandListInterface $commandList;
    private ?array $commandClassNames = null;

    public function __construct(
        CommandListInterface $commandList
    ) {
        $this->commandList = $commandList;
    }

    public function getClassNames(string $phpFileContent): array
    {
        if (!preg_match_all('/->find\(\s*([\'"])([a-zA-Z0-9_\-:]+)\1\s*\)/', $phpFileContent, $matches)) {
            return [];
        }

        $commandClassNames = $this->getCommandClassNames();
        $classnames = [];

        foreach ($matches[2] as $commandName) {
            if (!isset($commandClassNames[$commandName])) {
                continue;
            }

            $className = $commandClassNames[$commandName];
            if (str_starts_with($className, 'Symfony\\Component\\Console\\')) {
                continue;
            }

            $classnames[] = $className;
        }

        return $classnames;
    }

    private function getCommandClassNames(): array
    {
        if (is_array($this->commandClassNames)) {
            return $this->commandClassNames;
        }

        $this->commandClassNames = [];
        try {
            foreach ($this->commandList->getCommands() as $command) {
                $className = get_class($command);
                foreach (array_merge([$command->getName()], $command->getAliases()) as $commandName) {
                    if (!empty($commandName)) {
                        $this->commandClassNames[$commandName] = $className;
                    }
                }
            }
        } catch (Throwable $exception) {
            $this->commandClassNames = [];
        }

        return $this->commandClassNames;
    }
}
