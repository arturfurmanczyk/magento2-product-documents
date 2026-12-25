<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Controller\Adminhtml\Document;

use Furman\ProductDocuments\Model\SaveDocument;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Furman_ProductDocuments::manage';
    public const PERSISTOR_KEY = 'furman_document';
    public const KEPT_FIELDS = [
        'title',
        'type',
        'language',
        'version',
        'issue_date',
        'is_active',
        'store_ids',
        'sort_order',
        'skus',
    ];

    public function __construct(
        Context $context,
        private readonly SaveDocument $saveDocument,
        private readonly LoggerInterface $logger,
        private readonly DataPersistorInterface $dataPersistor
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $post = (array)$this->getRequest()->getPostValue();
        $file = $this->getRequest()->getFiles('file');
        $redirect = $this->resultRedirectFactory->create();

        try {
            $result = $this->saveDocument->execute($post, is_array($file) ? $file : null);
            $this->dataPersistor->clear(self::PERSISTOR_KEY);
            $this->messageManager->addSuccessMessage(__('The document has been saved.'));
            foreach ($result['warnings'] as $warning) {
                $this->messageManager->addWarningMessage($warning);
            }

            return $redirect->setPath('*/*/index');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical('Product document was not saved.', ['exception' => $e]);
            $this->messageManager->addErrorMessage(__('The document could not be saved.'));
        }

        $id = (int)$this->getRequest()->getPostValue('document_id');
        $this->dataPersistor->set(
            self::PERSISTOR_KEY,
            array_intersect_key($post, array_flip(array_merge(self::KEPT_FIELDS, ['document_id'])))
        );

        return $id ? $redirect->setPath('*/*/edit', ['id' => $id]) : $redirect->setPath('*/*/new');
    }
}
