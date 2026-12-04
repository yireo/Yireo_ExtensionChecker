<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\Scan;

use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Exception\NoClassNameException;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\PhpClass\ClassInspector;
use Yireo\ExtensionChecker\PhpClass\ModuleCollector;
use Yireo\ExtensionChecker\Scan\ScanDeprecatedClasses;

class ScanDeprecatedClassesTest extends TestCase
{
    public function testReportsOnlyDeprecatedClasses()
    {
        $moduleCollector = $this->createMock(ModuleCollector::class);
        $moduleCollector->method('getClassNamesFromModule')->with('Foo_Bar')
            ->willReturn(['Foo\Deprecated', 'Foo\Missing', 'Foo\Current']);

        $classInspector = $this->createMock(ClassInspector::class);
        $currentClass = '';
        $classInspector->method('setClassName')->willReturnCallback(
            function (string $className) use ($classInspector, &$currentClass) {
                if ($className === 'Foo\Missing') {
                    throw new NoClassNameException('Missing');
                }

                $currentClass = $className;
                return $classInspector;
            }
        );
        $classInspector->method('isDeprecated')->willReturnCallback(
            function () use (&$currentClass) {
                return $currentClass === 'Foo\Deprecated';
            }
        );

        $messageBucket = $this->createMock(MessageBucket::class);
        $messageBucket->expects($this->once())->method('add')->with(
            'Usage of class "Foo\Deprecated" is deprecated',
            MessageGroupLabels::GROUP_PHP_DEPRECATED,
            '',
            'Foo_Bar'
        );

        (new ScanDeprecatedClasses($messageBucket, $classInspector, $moduleCollector))->scan('Foo_Bar');
    }

    public function testReportsDeprecatedDependenciesOnce()
    {
        $moduleCollector = $this->createMock(ModuleCollector::class);
        $moduleCollector->method('getClassNamesFromModule')->with('Foo_Bar')
            ->willReturn(['Foo\First', 'Foo\Second']);

        $classInspector = $this->createMock(ClassInspector::class);
        $currentClass = '';
        $classInspector->method('setClassName')->willReturnCallback(
            function (string $className) use ($classInspector, &$currentClass) {
                $currentClass = $className;
                return $classInspector;
            }
        );
        $classInspector->method('getDependencies')->willReturnCallback(
            function () use (&$currentClass) {
                return in_array($currentClass, ['Foo\First', 'Foo\Second'], true)
                    ? ['Vendor\Legacy', 'Vendor\Current']
                    : [];
            }
        );
        $classInspector->method('isDeprecated')->willReturnCallback(
            function () use (&$currentClass) {
                return $currentClass === 'Vendor\Legacy';
            }
        );

        $messageBucket = $this->createMock(MessageBucket::class);
        $messageBucket->expects($this->once())->method('add')->with(
            'Usage of class "Vendor\Legacy" is deprecated',
            MessageGroupLabels::GROUP_PHP_DEPRECATED,
            '',
            'Foo_Bar'
        );

        (new ScanDeprecatedClasses($messageBucket, $classInspector, $moduleCollector))->scan('Foo_Bar');
    }
}
