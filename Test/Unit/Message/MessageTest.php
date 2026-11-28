<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\Message;

use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\Message\Message;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;

class MessageTest extends TestCase
{
    public function testGetters()
    {
        $message = new Message(new MessageGroupLabels(), 'Hello', MessageGroupLabels::GROUP_COMPOSER_ISSUES, 'Fix', 'Foo_Bar');

        $this->assertSame('Hello', $message->getMessage());
        $this->assertSame(MessageGroupLabels::GROUP_COMPOSER_ISSUES, $message->getGroup());
        $this->assertSame('Composer issues', $message->getGroupLabel());
        $this->assertSame('Fix', $message->getSuggestion());
        $this->assertSame('Foo_Bar', $message->getModule());
        $this->assertSame(
            ['message' => 'Hello', 'group' => 'GROUP_COMPOSER_ISSUES', 'suggestion' => 'Fix', 'module' => 'Foo_Bar'],
            $message->toArray()
        );
    }

    public function testUnknownGroupFallsBackToGroupAsLabel()
    {
        $message = new Message(new MessageGroupLabels(), 'Hello', 'Custom group');
        $this->assertSame('Custom group', $message->getGroupLabel());
        $this->assertSame('', $message->getSuggestion());
        $this->assertSame('', $message->getModule());
    }

    public function testOnlyDebugGroupIsDebug()
    {
        $this->assertTrue((new Message(new MessageGroupLabels(), 'x', MessageGroupLabels::GROUP_DEBUG))->isDebug());
        $this->assertFalse((new Message(new MessageGroupLabels(), 'x', MessageGroupLabels::GROUP_EXCEPTION))->isDebug());
        $this->assertFalse((new Message(new MessageGroupLabels(), 'x', MessageGroupLabels::GROUP_PHP_DEPRECATED))->isDebug());
    }
}
