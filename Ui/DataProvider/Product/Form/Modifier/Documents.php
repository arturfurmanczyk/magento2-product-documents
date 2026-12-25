<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Ui\DataProvider\Product\Form\Modifier;

use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\ResourceModel\Documents as DocumentResource;
use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Ui\DataProvider\Modifier\ModifierInterface;

/**
 * "Product Documents" fieldset on the product edit page.
 */
class Documents implements ModifierInterface
{
    private const RESOURCE = 'Furman_ProductDocuments::manage';

    public function __construct(
        private readonly DocumentResource $documents,
        private readonly LocatorInterface $locator,
        private readonly AuthorizationInterface $authorization,
        private readonly Config $config
    ) {
    }

    public function modifyData(array $data)
    {
        if (!$this->authorization->isAllowed(self::RESOURCE)) {
            return $data;
        }

        $productId = $this->locator->getProduct()->getId();
        $ids = $productId ? $this->documents->getIdsForProduct((int)$productId) : [];
        $data[$productId]['product']['furman_documents'] = array_map('strval', $ids);
        $data[$productId]['product']['furman_documents_present'] = '1';

        return $data;
    }

    public function modifyMeta(array $meta)
    {
        if (!$this->authorization->isAllowed(self::RESOURCE)) {
            return $meta;
        }

        $options = [];
        foreach ($this->documents->listAll() as $document) {
            $options[] = [
                'value' => (string)$document['document_id'],
                'label' => sprintf(
                    '%s (%s, %s)',
                    $document['title'],
                    __($this->config->getTypeLabel((string)$document['type'])),
                    $document['language']
                ),
            ];
        }

        $meta['furman_documents'] = [
            'arguments' => ['data' => ['config' => [
                'componentType' => 'fieldset',
                'label' => __('Product Documents'),
                'collapsible' => true,
                'dataScope' => 'data.product',
                'sortOrder' => 200,
            ]]],
            'children' => [
                'furman_documents' => $this->field([
                    'formElement' => 'multiselect',
                    'dataType' => 'text',
                    'label' => __('Documents'),
                    'dataScope' => 'furman_documents',
                    'options' => $options,
                ]),
                'furman_documents_present' => $this->field([
                    'formElement' => 'hidden',
                    'dataType' => 'text',
                    'dataScope' => 'furman_documents_present',
                    'value' => '1',
                ]),
            ],
        ];

        return $meta;
    }

    private function field(array $config): array
    {
        return ['arguments' => ['data' => ['config' => ['componentType' => 'field'] + $config]]];
    }
}
