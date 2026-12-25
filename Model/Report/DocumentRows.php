<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model\Report;

use Furman\ProductDocuments\Model\DocumentType;
use Magento\Framework\App\ResourceConnection;

class DocumentRows
{
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Documents (all types, active or not) assigned to the given products. A document of the required
     * type of a configurable product is also returned for each of the given products that is its child.
     *
     * @param array<int|string> $productIds
     * @return array<int, array{product_id: int, language: string, type: string, is_active: int}>
     */
    public function fetch(array $productIds, string $requiredType = DocumentType::SDS): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $parents = [];
        $links = $connection->select()
            ->from(
                ['l' => $this->resource->getTableName('catalog_product_super_link')],
                ['child_id' => 'l.product_id', 'parent_id' => 'l.parent_id']
            )
            ->where('l.product_id IN (?)', $productIds);
        foreach ($connection->fetchAll($links) as $link) {
            $parents[(int) $link['parent_id']][] = (int) $link['child_id'];
        }

        $select = $connection->select()
            ->from(
                ['dp' => $this->resource->getTableName('furman_document_product')],
                ['product_id' => 'dp.product_id']
            )
            ->join(
                ['d' => $this->resource->getTableName('furman_document')],
                'd.document_id = dp.document_id',
                ['language' => 'd.language', 'type' => 'd.type', 'is_active' => 'd.is_active']
            )
            ->where('dp.product_id IN (?)', array_values(array_unique(array_merge($productIds, array_keys($parents)))));

        $rows = [];
        foreach ($connection->fetchAll($select) as $row) {
            $productId = (int) $row['product_id'];
            $document = [
                'language' => (string) $row['language'],
                'type' => (string) $row['type'],
                'is_active' => (int) $row['is_active'],
            ];
            if (in_array($productId, $productIds, true)) {
                $rows[] = ['product_id' => $productId] + $document;
            }
            if ($document['type'] === $requiredType) {
                foreach ($parents[$productId] ?? [] as $childId) {
                    $rows[] = ['product_id' => $childId] + $document;
                }
            }
        }

        return $rows;
    }
}
