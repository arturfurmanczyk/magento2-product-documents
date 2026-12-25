<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Controller;

use Furman\ProductDocuments\Controller\Adminhtml\Report\Export;
use Furman\ProductDocuments\Model\Report\ReportBuilder;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Response\Http\FileFactory;
use PHPUnit\Framework\TestCase;

class ExportTest extends TestCase
{
    public function testLeavesNoFileBehind(): void
    {
        $content = $this->export('Soap');

        self::assertSame('string', $content['type']);
        self::assertTrue($content['rm']);
        self::assertStringContainsString('"A";"Soap";"2";"de";"pl";"no"', $content['value']);
    }

    public function testNeutralisesFormulas(): void
    {
        $cases = [
            '=1+1' => "\"'=1+1\"",
            '+1' => "\"'+1\"",
            '-1' => "\"'-1\"",
            '@A1' => "\"'@A1\"",
            "\tx" => "\"'\tx\"",
            "\rx" => "\"'\rx\"",
            '  =1+1' => "\"'  =1+1\"",
            "\u{00A0}=1" => "\"'\u{00A0}=1\"",
            '=a;b' => "\"'=a;b\"",
            'Soap,=1+1' => "\"Soap,'=1+1\"",
            'Soap; "=1' => "\"Soap; \"\"'=1\"",
            'Soap 5,5 l' => '"Soap 5,5 l"',
        ];

        foreach ($cases as $name => $cell) {
            self::assertStringContainsString('"A";' . $cell . ';"2"', $this->export((string)$name)['value']);
        }
    }

    private function export(string $name): array
    {
        $builder = new class ($name) extends ReportBuilder {
            public function __construct(private readonly string $name)
            {
            }

            public function build(): array
            {
                return [[
                    'sku' => 'A',
                    'name' => $this->name,
                    'qty' => 2.0,
                    'present' => ['de'],
                    'missing' => ['pl'],
                    'other_documents' => false,
                ]];
            }
        };
        $factory = new class extends FileFactory {
            public array $content = [];

            public function __construct()
            {
            }

            public function create($fileName, $content, $baseDir = 'root', $contentType = 'application/octet-stream', $contentLength = null)
            {
                $this->content = $content;

                return null;
            }
        };

        (new Export($this->createStub(Context::class), $builder, $factory))->execute();

        return $factory->content;
    }
}
