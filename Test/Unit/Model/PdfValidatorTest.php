<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model;

use Furman\ProductDocuments\Model\PdfValidator;
use PHPUnit\Framework\TestCase;

class PdfValidatorTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = (string)tempnam(sys_get_temp_dir(), 'furman');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testAcceptsPdf(): void
    {
        self::assertNull($this->validate("%PDF-1.4\n1 0 obj\n%%EOF\n"));
        self::assertNull($this->validate("%PDF-1.4\n%%EOF", 'CARD.PDF'));
    }

    public function testRejectsOtherFiles(): void
    {
        self::assertSame('The file name must end with .pdf.', $this->validate("%PDF-1.4\n%%EOF", 'a.pdf.php'));
        self::assertSame('The file is empty.', $this->validate(''));
        self::assertSame('The file is too large.', $this->validate("%PDF-1.4\n%%EOF", 'a.pdf', 5));
        self::assertSame('The file is not a PDF document.', $this->validate("<?php\n%PDF-1.4\n%%EOF"));
        self::assertSame('The PDF file is incomplete or damaged.', $this->validate("%PDF-1.4\n1 0 obj"));
        self::assertSame(
            'The file cannot be read.',
            (new PdfValidator())->validate($this->file . '.missing', 'a.pdf', 1000)
        );
    }

    public function testRejectsActiveContent(): void
    {
        $message = 'The PDF file must not contain JavaScript or launch actions.';

        foreach (['/S /JavaScript /JS (x)', '/S/Launch/F(x)', '/S /J#61vaScript'] as $action) {
            self::assertSame($message, $this->validate("%PDF-1.4\n<<" . $action . ">>\n%%EOF"), $action);
        }
        self::assertNull($this->validate("%PDF-1.4\n<</LaunchDate (x)>>\n%%EOF"));
    }

    private function validate(string $content, string $name = 'a.pdf', int $maxBytes = 1000): ?string
    {
        file_put_contents($this->file, $content);

        return (new PdfValidator())->validate($this->file, $name, $maxBytes);
    }
}
