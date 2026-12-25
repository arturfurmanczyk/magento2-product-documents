<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Observer;

use Furman\ProductDocuments\Model\ProductCacheTags;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Registry;

class SaveProductDocuments implements ObserverInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly AuthorizationInterface $authorization,
        private readonly Documents $documents,
        private readonly ManagerInterface $eventManager,
        private readonly Registry $registry
    ) {
    }

    public function execute(Observer $observer): void
    {
        $data = $this->request->getParam('product');
        if (!is_array($data)
            || empty($data['furman_documents_present'])
            || !$this->authorization->isAllowed('Furman_ProductDocuments::manage')
        ) {
            return;
        }

        $product = $observer->getEvent()->getProduct();
        $productId = (int)$product->getId();
        // Variations of a configurable product are saved in the same request and keep their own documents.
        // A new product has no id in the request; the product builder registers the edited instance.
        $editedId = (int)$this->request->getParam('id');
        $isEdited = $editedId
            ? $productId === $editedId
            : $product === $this->registry->registry('current_product');
        if (!$isEdited) {
            return;
        }

        $ids = array_filter(
            (array)($data['furman_documents'] ?? []),
            static fn ($id): bool => (is_string($id) || is_int($id)) && preg_match('/^[0-9]+\z/', (string)$id) === 1
        );
        $this->documents->setForProduct($productId, array_values(array_map('intval', $ids)));
        $this->eventManager->dispatch('clean_cache_by_tags', ['object' => new ProductCacheTags([$productId])]);
    }
}
