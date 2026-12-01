<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Unit\PhpClass;

use Magento\Framework\Filesystem\File\ReadFactory;
use PHPUnit\Framework\Constraint\TraversableContainsIdentical;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionChecker\PhpClass\Tokenizer;

class TokenizerTest extends TestCase
{
    public function testGetImportedClassnamesFromSource()
    {
        $readFactory = $this->getMockBuilder(ReadFactory::class)->disableOriginalConstructor()->getMock();
        $tokenizer = new Tokenizer($readFactory);

        $source = <<<EOF
<?php
use Foo\Bar;
use Foo2\Bar as Foo2Bar;
use Foo3\Bar as Foo3Bar, Foo4\Bar as Foo4Bar;

\$bar = new Bar;
\$bar2 = new Foo2Bar;
\$bar3 = new Foo3Bar;
\$bar4 = new Foo4Bar;
EOF;

        $importedClassnames = $tokenizer->getImportedClassnamesFromSource($source);
        $this->assertContains('Foo\Bar', $importedClassnames);
        $this->assertContains('Foo2\Bar', $importedClassnames);
        $this->assertContains('Foo3\Bar', $importedClassnames);
        $this->assertContains('Foo4\Bar', $importedClassnames);
    }

    public function testGetClassnamesFromStaticReferences()
    {
        $readFactory = $this->getMockBuilder(ReadFactory::class)->disableOriginalConstructor()->getMock();
        $tokenizer = new Tokenizer($readFactory);

        $source = <<<EOF
<?php
namespace Mainwebsite\AsyncTasks\Model;

use Mainwebsite\Configuration\Model\GeneralConfig;
use Vendor\Constants\Model\ClassReference;
use Vendor\Statics\Model\StaticHelper as Helper;

class Example
{
    public function execute(): array
    {
        return [
            GeneralConfig::SECOND_SLACK_URL,
            ClassReference::class,
            Helper::doSomething(),
            \Vendor\Inline\Model\InlineConfig::VALUE,
        ];
    }
}
EOF;

        $classNames = $tokenizer->getImportedClassnamesFromSource($source);
        $this->assertContains('Mainwebsite\Configuration\Model\GeneralConfig', $classNames);
        $this->assertContains('Vendor\Constants\Model\ClassReference', $classNames);
        $this->assertContains('Vendor\Statics\Model\StaticHelper', $classNames);
        $this->assertContains('Vendor\Inline\Model\InlineConfig', $classNames);
    }

    public function testGetClassnamesFromConstantInClassBody()
    {
        $readFactory = $this->getMockBuilder(ReadFactory::class)->disableOriginalConstructor()->getMock();
        $tokenizer = new Tokenizer($readFactory);

        $source = <<<EOF
<?php
namespace Foo\Module\Model;

use Bar\Module\Model\Config;

class Example
{
    public const URL = Config::URL;
    private string \$url = Config::OTHER_URL;
}
EOF;

        $this->assertContains('Bar\Module\Model\Config', $tokenizer->getImportedClassnamesFromSource($source));
    }
}
