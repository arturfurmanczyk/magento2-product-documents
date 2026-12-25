<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Anonymous daily download counters.
 */
class DownloadCounter
{
    private const TABLE = 'furman_document_download';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function record(int $documentId, int $storeId): void
    {
        $this->add($documentId, $storeId, gmdate('Y-m-d'), 1);
    }

    public function add(int $documentId, int $storeId, string $day, int $count): void
    {
        $this->resource->getConnection()->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            ['document_id' => $documentId, 'store_id' => $storeId, 'day' => $day, 'downloads' => $count],
            ['downloads' => new \Zend_Db_Expr('downloads + ' . $count)]
        );
    }

    /**
     * @return array document_id => number of downloads
     */
    public function totals(): array
    {
        $pairs = $this->resource->getConnection()->fetchPairs(
            'SELECT document_id, SUM(downloads) FROM ' . $this->resource->getTableName(self::TABLE)
            . ' GROUP BY document_id'
        );

        return array_map('intval', $pairs);
    }
}
