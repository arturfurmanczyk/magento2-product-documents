<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model\Report;

use DateTimeImmutable;
use DateTimeZone;
use Magento\Framework\App\ResourceConnection;

class SoldProducts
{
    private const PRODUCT_TYPES = ['simple', 'virtual'];
    private const CANCELED_STATE = 'canceled';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Sold quantities per product over the last $months months (orders in UTC, as stored by Magento).
     *
     * @return array<int, array{sku: string, product_id: int, name: ?string, qty: float}>
     */
    public function fetch(int $months): array
    {
        $connection = $this->resource->getConnection();
        $from = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('-' . max(1, $months) . ' months')
            ->format('Y-m-d H:i:s');

        $select = $connection->select()
            ->from(
                ['i' => $this->resource->getTableName('sales_order_item')],
                [
                    'product_id' => 'i.product_id',
                    'name' => new \Zend_Db_Expr('MAX(i.name)'),
                    'qty' => new \Zend_Db_Expr('SUM(i.qty_ordered)'),
                ]
            )
            ->join(
                ['o' => $this->resource->getTableName('sales_order')],
                'o.entity_id = i.order_id',
                []
            )
            ->join(
                ['p' => $this->resource->getTableName('catalog_product_entity')],
                'p.entity_id = i.product_id',
                ['sku' => new \Zend_Db_Expr('MAX(p.sku)')]
            )
            ->where('i.product_type IN (?)', self::PRODUCT_TYPES)
            ->where('(o.state IS NULL OR o.state <> ?)', self::CANCELED_STATE)
            ->where('o.created_at >= ?', $from)
            ->group('i.product_id');

        $rows = [];
        foreach ($connection->fetchAll($select) as $row) {
            $rows[] = [
                'sku' => (string) $row['sku'],
                'product_id' => (int) $row['product_id'],
                'name' => $row['name'] !== null ? (string) $row['name'] : null,
                'qty' => (float) $row['qty'],
            ];
        }

        return $rows;
    }
}
