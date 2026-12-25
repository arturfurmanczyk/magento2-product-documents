<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Storage of documents, their store views and product assignments.
 */
class Documents
{
    private const TABLE = 'furman_document';
    private const STORE_TABLE = 'furman_document_store';
    private const PRODUCT_TABLE = 'furman_document_product';
    private const CATALOG_TABLE = 'catalog_product_entity';
    private const SUPER_LINK_TABLE = 'catalog_product_super_link';

    private const COLUMNS = [
        'title',
        'type',
        'language',
        'version',
        'issue_date',
        'file_path',
        'file_name',
        'file_size',
        'sha256',
        'is_active',
        'sort_order',
        'legacy_id',
    ];

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function get(int $id): ?array
    {
        return $this->loadBy('document_id', $id);
    }

    public function getByLegacyId(int $legacyId): ?array
    {
        return $this->loadBy('legacy_id', $legacyId);
    }

    public function listAll(): array
    {
        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            'SELECT d.*, (SELECT COUNT(*) FROM ' . $this->table(self::PRODUCT_TABLE) . ' p'
            . ' WHERE p.document_id = d.document_id) AS product_count'
            . ' FROM ' . $this->table(self::TABLE) . ' d'
            . ' ORDER BY d.sort_order, d.document_id'
        );

        $stores = [];
        $storeRows = $connection->fetchAll(
            'SELECT document_id, store_id FROM ' . $this->table(self::STORE_TABLE) . ' ORDER BY store_id'
        );
        foreach ($storeRows as $storeRow) {
            $stores[(int)$storeRow['document_id']][] = (int)$storeRow['store_id'];
        }

        foreach ($rows as &$row) {
            $row['store_ids'] = $stores[(int)$row['document_id']] ?? [];
            $row['product_count'] = (int)$row['product_count'];
        }
        unset($row);

        return $rows;
    }

    public function save(array $data, array $storeIds, ?array $productIds): int
    {
        $connection = $this->resource->getConnection();
        $values = array_intersect_key($data, array_flip(self::COLUMNS));
        $id = (int)($data['document_id'] ?? 0);
        $storeIds = $this->toIds($storeIds);

        $connection->beginTransaction();
        try {
            if ($id) {
                if ($values) {
                    $connection->update($this->table(self::TABLE), $values, ['document_id = ?' => $id]);
                }
            } else {
                $connection->insert($this->table(self::TABLE), $values);
                $id = (int)$connection->lastInsertId($this->table(self::TABLE));
            }

            $connection->delete($this->table(self::STORE_TABLE), ['document_id = ?' => $id]);
            foreach ($storeIds as $storeId) {
                $connection->insert(
                    $this->table(self::STORE_TABLE),
                    ['document_id' => $id, 'store_id' => $storeId]
                );
            }

            if ($productIds !== null) {
                $this->replaceProducts($id, $this->toIds($productIds));
            }

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return $id;
    }

    public function delete(int $id): void
    {
        // Store, product and download rows are removed by the cascading foreign keys.
        $this->resource->getConnection()->delete($this->table(self::TABLE), ['document_id = ?' => $id]);
    }

    /**
     * Active documents of the product and, for a configurable product, of its children; each one once.
     * A document without store rows is never returned.
     *
     * @param int[] $childIds
     */
    public function getForProduct(int $productId, int $storeId, array $childIds = []): array
    {
        $connection = $this->resource->getConnection();
        $productIds = $this->toIds(array_merge([$productId], $childIds));
        $rows = $connection->fetchAll(
            'SELECT d.* FROM ' . $this->table(self::TABLE) . ' d'
            . ' INNER JOIN ' . $this->table(self::PRODUCT_TABLE) . ' p ON p.document_id = d.document_id'
            . ' WHERE ' . $connection->quoteInto('p.product_id IN (?)', $productIds) . ' AND d.is_active = 1'
            . ' AND EXISTS (SELECT 1 FROM ' . $this->table(self::STORE_TABLE) . ' s'
            . ' WHERE s.document_id = d.document_id AND s.store_id IN (0, ?))'
            . ' ORDER BY p.position, d.sort_order, d.document_id',
            [$storeId]
        );

        $documents = [];
        foreach ($rows as $row) {
            $documents[(int)$row['document_id']] ??= $row;
        }

        return array_values($documents);
    }

    /**
     * @return int[] ids of the simple products of a configurable product
     */
    public function getChildIds(int $productId): array
    {
        return array_map('intval', $this->resource->getConnection()->fetchCol(
            'SELECT product_id FROM ' . $this->table(self::SUPER_LINK_TABLE) . ' WHERE parent_id = ?',
            [$productId]
        ));
    }

    public function isAvailableInStore(array $document, int $storeId): bool
    {
        $storeIds = array_map('intval', $document['store_ids'] ?? []);

        return !empty($document['is_active'])
            && (in_array(0, $storeIds, true) || in_array($storeId, $storeIds, true));
    }

    /**
     * @return int[]
     */
    public function getIdsForProduct(int $productId): array
    {
        return array_map('intval', $this->resource->getConnection()->fetchCol(
            'SELECT document_id FROM ' . $this->table(self::PRODUCT_TABLE) . ' WHERE product_id = ?',
            [$productId]
        ));
    }

    public function setForProduct(int $productId, array $documentIds): void
    {
        $connection = $this->resource->getConnection();
        $documentIds = $this->toIds($documentIds);

        $connection->beginTransaction();
        try {
            $current = $this->getIdsForProduct($productId);

            $removed = array_values(array_diff($current, $documentIds));
            if ($removed) {
                $connection->delete(
                    $this->table(self::PRODUCT_TABLE),
                    ['product_id = ?' => $productId, 'document_id IN (?)' => $removed]
                );
            }

            foreach ($this->filterExisting(array_diff($documentIds, $current)) as $documentId) {
                $connection->insert(
                    $this->table(self::PRODUCT_TABLE),
                    ['document_id' => $documentId, 'product_id' => $productId, 'position' => 0]
                );
            }

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * Runs the work in one database transaction; save() can be used inside it.
     */
    public function transaction(callable $work): void
    {
        $connection = $this->resource->getConnection();

        $connection->beginTransaction();
        try {
            $work();
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * @return array sku => entity_id
     */
    public function getProductIdsBySkus(array $skus): array
    {
        if (!$skus) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $pairs = $connection->fetchPairs(
            'SELECT sku, entity_id FROM ' . $this->table(self::CATALOG_TABLE) . ' WHERE '
            . $connection->quoteInto('sku IN (?)', array_map('strval', array_values($skus)))
        );

        return array_map('intval', $pairs);
    }

    /**
     * @return array entity_id => sku
     */
    public function getSkusByProductIds(array $ids): array
    {
        $ids = $this->toIds($ids);
        if (!$ids) {
            return [];
        }

        $connection = $this->resource->getConnection();

        return $connection->fetchPairs(
            'SELECT entity_id, sku FROM ' . $this->table(self::CATALOG_TABLE) . ' WHERE '
            . $connection->quoteInto('entity_id IN (?)', $ids)
        );
    }

    private function loadBy(string $column, int $value): ?array
    {
        $connection = $this->resource->getConnection();
        $row = $connection->fetchRow(
            'SELECT * FROM ' . $this->table(self::TABLE) . ' WHERE ' . $column . ' = ?',
            [$value]
        );
        if (!$row) {
            return null;
        }

        $id = (int)$row['document_id'];
        $row['store_ids'] = array_map('intval', $connection->fetchCol(
            'SELECT store_id FROM ' . $this->table(self::STORE_TABLE) . ' WHERE document_id = ? ORDER BY store_id',
            [$id]
        ));
        $row['product_ids'] = array_map('intval', $connection->fetchCol(
            'SELECT product_id FROM ' . $this->table(self::PRODUCT_TABLE)
            . ' WHERE document_id = ? ORDER BY position, product_id',
            [$id]
        ));

        return $row;
    }

    private function replaceProducts(int $documentId, array $productIds): void
    {
        $connection = $this->resource->getConnection();
        $positions = $connection->fetchPairs(
            'SELECT product_id, position FROM ' . $this->table(self::PRODUCT_TABLE) . ' WHERE document_id = ?',
            [$documentId]
        );

        $connection->delete($this->table(self::PRODUCT_TABLE), ['document_id = ?' => $documentId]);
        foreach ($productIds as $productId) {
            $connection->insert($this->table(self::PRODUCT_TABLE), [
                'document_id' => $documentId,
                'product_id' => $productId,
                'position' => (int)($positions[$productId] ?? 0),
            ]);
        }
    }

    /**
     * Leaves out documents deleted meanwhile; the lock keeps the others until the transaction ends.
     *
     * @return int[]
     */
    private function filterExisting(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        $connection = $this->resource->getConnection();

        return array_map('intval', $connection->fetchCol(
            'SELECT document_id FROM ' . $this->table(self::TABLE) . ' WHERE '
            . $connection->quoteInto('document_id IN (?)', array_values($ids)) . ' FOR UPDATE'
        ));
    }

    /**
     * @return int[]
     */
    private function toIds(array $ids): array
    {
        return array_values(array_unique(array_map('intval', $ids)));
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
