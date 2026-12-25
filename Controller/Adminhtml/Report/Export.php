<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Controller\Adminhtml\Report;

use Furman\ProductDocuments\Model\Report\ReportBuilder;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;

class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Furman_ProductDocuments::report';

    private const BOM = "\xEF\xBB\xBF";
    private const DELIMITER = ';';
    // Leading tab or CR, or a formula character after any whitespace.
    private const FORMULA_START = '/^(?:[\t\r]|[\s\p{Z}]*[=+\-@])/u';
    // The same after a separator: a spreadsheet splitting there would start a new cell.
    private const FORMULA_AFTER_SEPARATOR = '/([;,\t\r\n][\s\p{Z}"]*)(?=[=+\-@])/u';

    public function __construct(
        Context $context,
        private readonly ReportBuilder $reportBuilder,
        private readonly FileFactory $fileFactory
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $lines = [$this->csvLine(['SKU', 'Name', 'Qty', 'Present', 'Missing', 'Other documents'])];
        foreach ($this->reportBuilder->build() as $row) {
            $lines[] = $this->csvLine([
                $row['sku'],
                $row['name'] ?? '',
                $row['qty'],
                implode(', ', $row['present']),
                implode(', ', $row['missing']),
                $row['other_documents'] ? (string) __('yes') : (string) __('no'),
            ]);
        }

        $content = self::BOM . implode("\r\n", $lines) . "\r\n";
        $fileName = 'missing-sds-' . date('Y-m-d') . '.csv';

        // "rm" removes the file from var/ once it has been sent.
        return $this->fileFactory->create(
            $fileName,
            ['type' => 'string', 'value' => $content, 'rm' => true],
            DirectoryList::VAR_DIR,
            'text/csv'
        );
    }

    /**
     * @param array<int, mixed> $values
     */
    private function csvLine(array $values): string
    {
        return implode(self::DELIMITER, array_map(fn ($value): string => $this->csvCell((string) $value), $values));
    }

    private function csvCell(string $value): string
    {
        // preg_match() returns false for invalid UTF-8; such a value is prefixed as well.
        $startsFormula = preg_match(self::FORMULA_START, $value) !== 0;
        $value = preg_replace(self::FORMULA_AFTER_SEPARATOR, "$1'", $value) ?? $value;
        if ($startsFormula) {
            $value = "'" . $value;
        }

        // Always quoted, so that no separator inside a value can split it.
        return '"' . str_replace('"', '""', $value) . '"';
    }
}
