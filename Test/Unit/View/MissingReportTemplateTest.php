<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\View;

use PHPUnit\Framework\TestCase;

class MissingReportTemplateTest extends TestCase
{
    public function testShowsEscapedRowsAndTheExportLink(): void
    {
        $html = $this->render([[
            'sku' => '<b>A</b>',
            'name' => null,
            'qty' => '3.0000',
            'present' => ['de'],
            'missing' => ['en', 'pl'],
            'other_documents' => true,
        ]]);

        self::assertStringContainsString('last 12 months', $html);
        self::assertStringContainsString('in: de, en, pl', $html);
        self::assertStringContainsString('type &quot;Certificate&quot;', $html);
        self::assertStringContainsString('href="https://example.test/export?a=1&amp;b=2"', $html);
        self::assertStringContainsString('<td>&lt;b&gt;A&lt;/b&gt;</td>', $html);
        self::assertStringContainsString('<td>3</td>', $html);
        self::assertStringContainsString('<td>en, pl</td>', $html);
        self::assertStringContainsString('<td>yes</td>', $html);
        self::assertStringNotContainsString('No missing documents.', $html);
    }

    public function testSaysThatNothingIsMissing(): void
    {
        $html = $this->render([]);

        self::assertStringContainsString('No missing documents.', $html);
        self::assertStringNotContainsString('<table', $html);
    }

    private function render(array $rows): string
    {
        $block = new class ($rows) {
            public function __construct(private readonly array $rows)
            {
            }

            public function getRows(): array
            {
                return $this->rows;
            }

            public function getMonths(): int
            {
                return 12;
            }

            public function getLanguages(): array
            {
                return ['de', 'en', 'pl'];
            }

            public function getRequiredTypeLabel(): string
            {
                return 'Certificate';
            }

            public function getExportUrl(): string
            {
                return 'https://example.test/export?a=1&b=2';
            }
        };
        $escaper = new class {
            public function escapeHtml($value): string
            {
                return htmlspecialchars((string)$value);
            }

            public function escapeUrl($value): string
            {
                return htmlspecialchars((string)$value);
            }
        };
        $template = file_get_contents(dirname(__DIR__, 3) . '/view/adminhtml/templates/report/missing.phtml');

        ob_start();
        // Evaluated inside a namespace that has its own __(), like the models in bootstrap-local.php.
        eval('namespace Furman\ProductDocuments\Model; ?>' . $template);

        return (string)ob_get_clean();
    }
}
