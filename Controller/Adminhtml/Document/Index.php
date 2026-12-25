<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Controller\Adminhtml\Document;

use Furman\ProductDocuments\Block\Adminhtml\Document as DocumentBlock;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Furman_ProductDocuments::manage';

    public function execute()
    {
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->setActiveMenu(self::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()->prepend(__('Product Documents'));
        $page->addContent($page->getLayout()->createBlock(DocumentBlock::class));

        return $page;
    }
}
