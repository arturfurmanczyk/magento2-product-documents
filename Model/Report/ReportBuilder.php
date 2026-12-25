<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model\Report;

use Furman\ProductDocuments\Model\Config;

class ReportBuilder
{
    public function __construct(
        private readonly Config $config,
        private readonly SoldProducts $soldProducts,
        private readonly DocumentRows $documentRows,
        private readonly MissingCalculator $calculator
    ) {
    }

    /**
     * @return array<int, array{sku: string, name: ?string, qty: mixed, present: string[], missing: string[], other_documents: bool}>
     */
    public function build(): array
    {
        $sold = $this->soldProducts->fetch($this->config->getReportMonths());
        $type = $this->config->getReportType();
        $documents = $this->documentRows->fetch(array_column($sold, 'product_id'), $type);

        return $this->calculator->calculate(
            $sold,
            $documents,
            $this->config->getReportLanguages(),
            $this->config->getIgnoredSkus(),
            $type
        );
    }
}
