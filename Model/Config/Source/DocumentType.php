<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model\Config\Source;

use Furman\ProductDocuments\Model\Config;
use Magento\Framework\Data\OptionSourceInterface;

class DocumentType implements OptionSourceInterface
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->config->getDocumentTypes() as $value => $label) {
            $options[] = ['value' => $value, 'label' => (string) __($label)];
        }

        return $options;
    }
}
