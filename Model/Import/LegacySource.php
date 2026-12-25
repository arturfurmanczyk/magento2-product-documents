<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model\Import;

use Magento\Framework\App\ResourceConnection;

/**
 * Reads the data of Mageplaza_ProductAttachments. Never writes anything.
 */
class LegacySource
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Whether the tables of Mageplaza_ProductAttachments exist in this shop.
     */
    public function isAvailable(): bool
    {
        return $this->resource->getConnection()->isTableExists($this->table('mageplaza_productattachments_file'));
    }

    public function getFiles(): array
    {
        return $this->resource->getConnection()->fetchAll(
            'SELECT * FROM ' . $this->table('mageplaza_productattachments_file') . ' ORDER BY file_id'
        );
    }

    /**
     * @return int[]
     */
    public function getProductIds(int $fileId): array
    {
        return array_map('intval', $this->resource->getConnection()->fetchCol(
            'SELECT entity_id FROM ' . $this->table('mageplaza_productattachments_file_product')
            . ' WHERE file_id = ? ORDER BY entity_id',
            [$fileId]
        ));
    }

    /**
     * @return array rows with the keys store_id, day and downloads
     */
    public function getDownloads(int $fileId): array
    {
        if (!$this->resource->getConnection()->isTableExists($this->table('mageplaza_productattachments_log'))) {
            return [];
        }

        return $this->resource->getConnection()->fetchAll(
            'SELECT store_id, DATE(created_at) AS day, COUNT(*) AS downloads FROM '
            . $this->table('mageplaza_productattachments_log')
            . ' WHERE file_id = ? GROUP BY store_id, DATE(created_at)',
            [$fileId]
        );
    }

    /**
     * @return int[] ids of the existing store views, including 0
     */
    public function getStoreIds(): array
    {
        return array_map('intval', $this->resource->getConnection()->fetchCol(
            'SELECT store_id FROM ' . $this->table('store')
        ));
    }

    /**
     * @return int[] ids of the existing customer groups
     */
    public function getCustomerGroupIds(): array
    {
        return array_map('intval', $this->resource->getConnection()->fetchCol(
            'SELECT customer_group_id FROM ' . $this->table('customer_group')
        ));
    }

    public function hasSavedSetting(string $path, string $scope, int $scopeId): bool
    {
        return (bool)$this->resource->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->table('core_config_data')
            . ' WHERE path = ? AND scope = ? AND scope_id = ?',
            [$path, $scope, $scopeId]
        );
    }

    /**
     * @return array rows with the keys scope, scope_id, path and value
     */
    public function getSettings(): array
    {
        return $this->resource->getConnection()->fetchAll(
            'SELECT scope, scope_id, path, value FROM ' . $this->table('core_config_data')
            . " WHERE path IN ('productattachments/general/enabled', 'productattachments/general/title')"
            . ' ORDER BY path, scope, scope_id'
        );
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
