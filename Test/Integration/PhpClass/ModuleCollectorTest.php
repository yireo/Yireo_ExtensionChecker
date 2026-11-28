<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\PhpClass;

use Magento\Framework\App\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Console\Command\ScanCommand;
use Yireo\ExtensionChecker\Console\OutputSanitizer;
use Yireo\ExtensionChecker\PhpClass\ModuleCollector;
use Yireo\ExtensionChecker\Scan\Scan;
use Yireo\ExtensionChecker\Suggestion\SuggestionInterface;

class ModuleCollectorTest extends TestCase
{
    public function testGetClassNamesFromThisModule()
    {
        $classNames = ObjectManager::getInstance()->get(ModuleCollector::class)
            ->getClassNamesFromModule('Yireo_ExtensionChecker');

        $this->assertContains(Scan::class, $classNames);
        $this->assertContains(ScanCommand::class, $classNames);
        $this->assertContains(SuggestionInterface::class, $classNames);
        $this->assertContains(OutputSanitizer::class, $classNames);
        $this->assertContains(self::class, $classNames);
    }
}
