<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Controller\Adminhtml\Document;

use Furman\ProductDocuments\Block\Adminhtml\Document\Edit as EditBlock;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Registry;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Furman_ProductDocuments::manage';

    public function __construct(
        Context $context,
        private readonly Documents $documents,
        private readonly Registry $registry
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $id = (int)$this->getRequest()->getParam('id');
        $document = $id ? $this->documents->get($id) : null;
        if ($id && $document === null) {
            $this->messageManager->addErrorMessage(__('This document no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }

        $this->registry->register('furman_document', $document ?? []);

        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->setActiveMenu(self::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()->prepend($document ? $document['title'] : __('New Document'));
        $page->addContent($page->getLayout()->createBlock(EditBlock::class));

        return $page;
    }
}
