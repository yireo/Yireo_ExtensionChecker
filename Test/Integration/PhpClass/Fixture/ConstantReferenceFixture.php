<?php declare(strict_types=1);

namespace Yireo\ExtensionChecker\Test\Integration\PhpClass\Fixture;

use Magento\Framework\App\Area;

class ConstantReferenceFixture
{
    public function getArea(): string
    {
        return Area::AREA_FRONTEND;
    }
}
