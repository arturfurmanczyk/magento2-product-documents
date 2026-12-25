<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Controller\Adminhtml\Document;

use Furman\ProductDocuments\Model\ProductCacheTags;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;

class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Furman_ProductDocuments::manage';

    public function __construct(Context $context, private readonly Documents $documents)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $id = (int)$this->getRequest()->getParam('id');
        $document = $id ? $this->documents->get($id) : null;

        if ($document === null) {
            $this->messageManager->addErrorMessage(__('This document no longer exists.'));
        } else {
            $this->documents->delete($id);
            $this->_eventManager->dispatch(
                'clean_cache_by_tags',
                ['object' => new ProductCacheTags($document['product_ids'])]
            );
            $this->messageManager->addSuccessMessage(__('The document has been deleted.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
