<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Block\Adminhtml\Document;

use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\ResourceModel\DownloadCounter;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Block\Widget\Grid\Extended;
use Magento\Backend\Helper\Data as BackendHelper;
use Magento\Framework\Data\Collection;
use Magento\Framework\Data\CollectionFactory;
use Magento\Framework\DataObject;
use Magento\Store\Model\System\Store as SystemStore;

class Grid extends Extended
{
    public function __construct(
        Context $context,
        BackendHelper $backendHelper,
        private readonly Documents $documents,
        private readonly DownloadCounter $counter,
        private readonly CollectionFactory $collectionFactory,
        private readonly SystemStore $systemStore,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $backendHelper, $data);
    }

    protected function _construct()
    {
        parent::_construct();
        $this->setId('furmanDocumentGrid');
        // The collection is held in memory, so it cannot be paged or filtered.
        $this->setPagerVisibility(false);
        $this->setFilterVisibility(false);
    }

    protected function _prepareCollection()
    {
        /** @var Collection $collection */
        $collection = $this->collectionFactory->create();
        $downloads = $this->counter->totals();

        foreach ($this->documents->listAll() as $document) {
            $id = (int)$document['document_id'];
            $document['id'] = $id;
            $document['type_label'] = (string)__($this->config->getTypeLabel((string)$document['type']));
            $document['active_label'] = (string)($document['is_active'] ? __('Yes') : __('No'));
            $document['stores_label'] = $this->getStoreNames($document['store_ids']);
            $document['downloads'] = $downloads[$id] ?? 0;
            $collection->addItem(new DataObject($document));
        }

        $this->setCollection($collection);

        return parent::_prepareCollection();
    }

    protected function _prepareColumns()
    {
        $columns = [
            'id' => __('ID'),
            'title' => __('Title'),
            'type_label' => __('Type'),
            'language' => __('Language'),
            'version' => __('Version'),
            'issue_date' => __('Issue Date'),
            'active_label' => __('Active'),
            'stores_label' => __('Store Views'),
            'product_count' => __('Products'),
            'downloads' => __('Downloads'),
        ];
        foreach ($columns as $index => $header) {
            $this->addColumn($index, ['header' => $header, 'index' => $index, 'sortable' => false]);
        }

        $this->addColumn('action', [
            'header' => __('Action'),
            'type' => 'action',
            'getter' => 'getId',
            'actions' => [['caption' => __('Edit'), 'url' => ['base' => '*/*/edit'], 'field' => 'id']],
            'sortable' => false,
            'filter' => false,
        ]);

        return parent::_prepareColumns();
    }

    public function getRowUrl($row)
    {
        return $this->getUrl('*/*/edit', ['id' => $row->getId()]);
    }

    private function getStoreNames(array $storeIds): string
    {
        $names = [];
        foreach ($storeIds as $storeId) {
            $names[] = $storeId === 0
                ? (string)__('All Store Views')
                : (string)($this->systemStore->getStoreName($storeId) ?? $storeId);
        }

        return implode(', ', $names);
    }
}
