<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Controller\Adminhtml\Report;

use Furman\ProductDocuments\Block\Adminhtml\Report\Missing as MissingBlock;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Furman_ProductDocuments::report';

    public function execute()
    {
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->setActiveMenu(self::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()->prepend(__('Missing documents'));

        $block = $page->getLayout()->createBlock(MissingBlock::class);
        $block->setTemplate('Furman_ProductDocuments::report/missing.phtml');
        $page->addContent($block);

        return $page;
    }
}
