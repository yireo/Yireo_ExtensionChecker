<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\PhpClass;

use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use Yireo\ExtensionChecker\Component\Component;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Exception\ComponentNotFoundException;
use Yireo\ExtensionChecker\Exception\NoClassNameException;
use Yireo\ExtensionChecker\Message\Message;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;
use Yireo\ExtensionChecker\PhpClass\ClassInspector;
use Yireo\ExtensionChecker\PhpClass\ComponentCollector;

class ComponentCollectorTest extends TestCase
{
    public function testSkipsClassesWithoutComponent()
    {
        $runtimeConfig = (new RuntimeConfig())->setVerbose(true);
        $messageBucket = $this->getMessageBucket($runtimeConfig);
        $componentCollector = new ComponentCollector($this->getClassInspector(), $messageBucket);

        $components = $componentCollector->getComponentsByClasses([
            'Foo\Found',
            'Foo\NoClass',
            'Foo\NoComponent',
            'Foo\Reflection',
        ]);

        $this->assertCount(1, $components);
        $this->assertSame('Foo_Found', $components[0]->getComponentName());

        $messages = array_map(fn (Message $message) => $message->getMessage(), $messageBucket->getMessages());
        $this->assertContains('Found class "Foo\NoClass"', $messages);
        $this->assertContains('Found component "Foo_Found" for class "Foo\Found"', $messages);
        $this->assertContains('No class', $messages);
        $this->assertContains('No component', $messages);
        $this->assertContains('No reflection', $messages);
    }

    public function testNoDebugMessagesWhenNotVerbose()
    {
        $messageBucket = $this->getMessageBucket(new RuntimeConfig());
        $componentCollector = new ComponentCollector($this->getClassInspector(), $messageBucket);

        $componentCollector->getComponentsByClasses(['Foo\Found', 'Foo\NoClass']);

        $this->assertSame([], $messageBucket->getMessages());
    }

    private function getClassInspector(): ClassInspector
    {
        $classInspector = $this->createMock(ClassInspector::class);
        $currentClass = '';
        $classInspector->method('setClassName')->willReturnCallback(
            function (string $className) use ($classInspector, &$currentClass) {
                if ($className === 'Foo\NoClass') {
                    throw new NoClassNameException('No class');
                }

                $currentClass = $className;
                return $classInspector;
            }
        );
        $classInspector->method('getComponentByClass')->willReturnCallback(
            function () use (&$currentClass) {
                return match ($currentClass) {
                    'Foo\Found' => new Component('Foo_Found'),
                    'Foo\Reflection' => throw new ReflectionException('No reflection'),
                    default => throw new ComponentNotFoundException('No component'),
                };
            }
        );

        return $classInspector;
    }

    private function getMessageBucket(RuntimeConfig $runtimeConfig): MessageBucket
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturnCallback(
            fn (string $className, array $arguments) => new Message(
                new MessageGroupLabels(),
                $arguments['message'],
                $arguments['group'],
                $arguments['suggestion'],
                $arguments['module']
            )
        );

        return new MessageBucket($objectManager, $runtimeConfig);
    }
}
