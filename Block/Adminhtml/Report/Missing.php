<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Block\Adminhtml\Report;

use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\Report\ReportBuilder;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

class Missing extends Template
{
    private ?array $rows = null;

    public function __construct(
        Context $context,
        private readonly Config $config,
        private readonly ReportBuilder $reportBuilder,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getMonths(): int
    {
        return $this->config->getReportMonths();
    }

    /**
     * @return string[]
     */
    public function getLanguages(): array
    {
        return $this->config->getReportLanguages();
    }

    public function getRequiredTypeLabel(): string
    {
        return (string)__($this->config->getTypeLabel($this->config->getReportType()));
    }

    /**
     * @return array<int, array{sku: string, name: ?string, qty: mixed, present: string[], missing: string[], other_documents: bool}>
     */
    public function getRows(): array
    {
        if ($this->rows === null) {
            $this->rows = $this->reportBuilder->build();
        }

        return $this->rows;
    }

    public function getExportUrl(): string
    {
        return $this->getUrl('furman_documents/report/export');
    }
}
