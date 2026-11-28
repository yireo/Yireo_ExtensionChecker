<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\Message;

use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Config\RuntimeConfig;
use Yireo\ExtensionChecker\Message\Message;
use Yireo\ExtensionChecker\Message\MessageBucket;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;

class MessageBucketTest extends TestCase
{
    public function testAddAndClean()
    {
        $messageBucket = $this->getMessageBucket(new RuntimeConfig());
        $messageBucket->add('First', MessageGroupLabels::GROUP_COMPOSER_ISSUES, 'Suggestion', 'Foo_Bar');
        $messageBucket->add('Second', MessageGroupLabels::GROUP_PHP_DEPRECATED);

        $messages = $messageBucket->getMessages();
        $this->assertCount(2, $messages);
        $this->assertSame(
            ['message' => 'First', 'group' => 'GROUP_COMPOSER_ISSUES', 'suggestion' => 'Suggestion', 'module' => 'Foo_Bar'],
            $messages[0]->toArray()
        );
        $this->assertSame('Second', $messages[1]->getMessage());

        $messageBucket->clean();
        $this->assertSame([], $messageBucket->getMessages());
    }

    public function testDebugIsOnlyAddedWhenVerbose()
    {
        $runtimeConfig = new RuntimeConfig();
        $messageBucket = $this->getMessageBucket($runtimeConfig);

        $messageBucket->debug('Hidden');
        $this->assertSame([], $messageBucket->getMessages());

        $runtimeConfig->setVerbose(true);
        $messageBucket->debug('Shown');
        $messages = $messageBucket->getMessages();
        $this->assertCount(1, $messages);
        $this->assertSame('Shown', $messages[0]->getMessage());
        $this->assertTrue($messages[0]->isDebug());
    }

    private function getMessageBucket(RuntimeConfig $runtimeConfig): MessageBucket
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturnCallback(
            function (string $className, array $arguments) {
                $this->assertSame(Message::class, $className);
                return new Message(
                    new MessageGroupLabels(),
                    $arguments['message'],
                    $arguments['group'],
                    $arguments['suggestion'],
                    $arguments['module']
                );
            }
        );

        return new MessageBucket($objectManager, $runtimeConfig);
    }
}
