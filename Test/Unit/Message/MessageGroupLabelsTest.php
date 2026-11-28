<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\Message;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Yireo\ExtensionChecker\Message\MessageGroupLabels;

class MessageGroupLabelsTest extends TestCase
{
    public function testEveryGroupHasLabel()
    {
        $labels = (new MessageGroupLabels())->get();
        $groups = (new ReflectionClass(MessageGroupLabels::class))->getConstants();

        $this->assertSame(array_values($groups), array_keys($labels));
        foreach ($labels as $label) {
            $this->assertNotSame('', $label);
        }
    }
}
