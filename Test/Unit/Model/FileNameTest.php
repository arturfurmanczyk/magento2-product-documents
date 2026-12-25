<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model;

use Furman\ProductDocuments\Model\FileName;
use PHPUnit\Framework\TestCase;

class FileNameTest extends TestCase
{
    public function testSanitize(): void
    {
        self::assertSame('Karta żółta (PL).pdf', FileName::sanitize('Karta żółta (PL).PDF'));
        self::assertSame('card.pdf', FileName::sanitize('C:\\fakepath\\card.pdf'));
        self::assertSame('passwd.pdf', FileName::sanitize('../../etc/passwd'));
        self::assertSame('a_b.pdf', FileName::sanitize("a\"\r\n;b.pdf"));
        self::assertSame('a_b.pdf', FileName::sanitize("a\xFFb.pdf"));
        self::assertSame('document.pdf', FileName::sanitize('.pdf'));
        self::assertSame(204, mb_strlen(FileName::sanitize(str_repeat('ż', 300) . '.pdf'), 'UTF-8'));
    }
}
