<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model;

use Furman\ProductDocuments\Model\SkuList;
use PHPUnit\Framework\TestCase;

class SkuListTest extends TestCase
{
    public function testParse(): void
    {
        self::assertSame(
            ['ABC/001', 'B 2', 'c3', 'D4'],
            SkuList::parse(" ABC/001\r\nB 2, c3;\tD4\n\nabc/001,C3")
        );
        self::assertSame([], SkuList::parse(" ,;\n"));
    }
}
