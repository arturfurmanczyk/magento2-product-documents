<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model\ResourceModel;

use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Furman\ProductDocuments\Model\ResourceModel\DownloadCounter;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\TestCase;

class DocumentsTest extends TestCase
{
    private object $connection;
    private ResourceConnection $resource;

    protected function setUp(): void
    {
        $this->connection = new class {
            public array $log = [];
            public bool $failInsert = false;

            public function beginTransaction(): void
            {
                $this->log[] = ['begin'];
            }

            public function commit(): void
            {
                $this->log[] = ['commit'];
            }

            public function rollBack(): void
            {
                $this->log[] = ['rollback'];
            }

            public function insert(string $table, array $data): void
            {
                if ($this->failInsert) {
                    throw new \RuntimeException('fail');
                }
                $this->log[] = ['insert', $table, $data];
            }

            public function update(string $table, array $data, array $where): void
            {
                $this->log[] = ['update', $table, $data, $where];
            }

            public function delete(string $table, array $where): void
            {
                $this->log[] = ['delete', $table, $where];
            }

            public function lastInsertId(string $table): string
            {
                return '7';
            }

            public array $pairs = [5 => '3'];
            public array|false $row = false;

            public function fetchPairs(string $sql, array $bind = []): array
            {
                return $this->pairs;
            }

            public function fetchRow(string $sql, array $bind = []): array|false
            {
                return $this->row;
            }

            public array $existing = ['1', '2'];

            public array $rows = [];
            public string $sql = '';

            public function fetchAll(string $sql, array $bind = []): array
            {
                $this->sql = $sql;

                return $this->rows;
            }

            public function fetchCol(string $sql, array $bind = []): array
            {
                return str_contains($sql, 'FOR UPDATE') ? $this->existing : ['1', '2'];
            }

            public function quoteInto(string $text, array $value): string
            {
                return str_replace('?', "'" . implode("','", $value) . "'", $text);
            }

            public function insertOnDuplicate(string $table, array $data, array $fields): void
            {
                $this->log[] = ['upsert', $table, $data, $fields];
            }
        };

        $this->resource = new class ($this->connection) extends ResourceConnection {
            public function __construct(private readonly object $adapter)
            {
            }

            public function getConnection($resourceName = 'default')
            {
                return $this->adapter;
            }

            public function getTableName($modelEntity, $connectionName = 'default')
            {
                return $modelEntity;
            }
        };
    }

    public function testInsertWritesWhitelistedColumnsInTransaction(): void
    {
        $id = (new Documents($this->resource))->save(['title' => 'A', 'evil' => 'x'], [], null);

        self::assertSame(7, $id);
        self::assertSame([
            ['begin'],
            ['insert', 'furman_document', ['title' => 'A']],
            ['delete', 'furman_document_store', ['document_id = ?' => 7]],
            ['commit'],
        ], $this->connection->log);
    }

    public function testUpdateKeepsProductPositions(): void
    {
        (new Documents($this->resource))->save(['document_id' => 2, 'title' => 'B'], [1], [5, 6]);

        self::assertContains(['update', 'furman_document', ['title' => 'B'], ['document_id = ?' => 2]], $this->connection->log);
        self::assertContains(
            ['insert', 'furman_document_product', ['document_id' => 2, 'product_id' => 5, 'position' => 3]],
            $this->connection->log
        );
        self::assertContains(
            ['insert', 'furman_document_product', ['document_id' => 2, 'product_id' => 6, 'position' => 0]],
            $this->connection->log
        );
    }

    public function testSaveRollsBackOnError(): void
    {
        $this->connection->failInsert = true;

        try {
            (new Documents($this->resource))->save(['title' => 'A'], [], null);
            self::fail('Exception expected');
        } catch (\RuntimeException $e) {
            self::assertSame([['begin'], ['rollback']], $this->connection->log);
        }
    }

    public function testSetForProductIgnoresDocumentsDeletedMeanwhile(): void
    {
        $this->connection->existing = ['8'];

        (new Documents($this->resource))->setForProduct(20, [1, 2, 8, 9]);

        self::assertSame([
            ['begin'],
            ['insert', 'furman_document_product', ['document_id' => 8, 'product_id' => 20, 'position' => 0]],
            ['commit'],
        ], $this->connection->log);
    }

    public function testTransactionCommitsOrRollsBack(): void
    {
        $documents = new Documents($this->resource);
        $documents->transaction(static function (): void {
        });
        try {
            $documents->transaction(static function (): void {
                throw new \RuntimeException('fail');
            });
            self::fail('Exception expected');
        } catch (\RuntimeException $e) {
            self::assertSame([['begin'], ['commit'], ['begin'], ['rollback']], $this->connection->log);
        }
    }

    public function testAvailability(): void
    {
        $documents = new Documents($this->resource);

        self::assertTrue($documents->isAvailableInStore(['is_active' => '1', 'store_ids' => [0]], 2));
        self::assertFalse($documents->isAvailableInStore(['is_active' => '1', 'store_ids' => [1]], 2));
        self::assertFalse($documents->isAvailableInStore(['is_active' => '0', 'store_ids' => [0]], 2));
    }

    public function testDocumentWithoutStoreRowsIsHidden(): void
    {
        $documents = new Documents($this->resource);

        self::assertFalse($documents->isAvailableInStore(['is_active' => '1', 'store_ids' => []], 1));
        $documents->getForProduct(20, 1);
        self::assertStringContainsString('AND EXISTS (SELECT 1 FROM furman_document_store', $this->connection->sql);
    }

    public function testDocumentsOfChildProductsAreAddedOnce(): void
    {
        $this->connection->rows = [['document_id' => '4'], ['document_id' => '5'], ['document_id' => '4']];
        $documents = new Documents($this->resource);

        $result = $documents->getForProduct(20, 1, [21, 22]);

        self::assertSame([['document_id' => '4'], ['document_id' => '5']], $result);
        self::assertStringContainsString("p.product_id IN ('20','21','22') AND d.is_active = 1", $this->connection->sql);
        self::assertSame([1, 2], $documents->getChildIds(20));
    }

    public function testProductIdsBySkus(): void
    {
        $this->connection->pairs = ['ABC' => '12'];
        $documents = new Documents($this->resource);

        self::assertSame(['ABC' => 12], $documents->getProductIdsBySkus(['ABC']));
        self::assertSame([], $documents->getProductIdsBySkus([]));
    }

    public function testGetReturnsNullForMissingDocument(): void
    {
        $documents = new Documents($this->resource);

        self::assertNull($documents->get(9));
        self::assertNull($documents->getByLegacyId(9));
    }

    public function testGetReturnsDocumentWithStoresAndProducts(): void
    {
        $this->connection->row = ['document_id' => '3', 'title' => 'A'];
        $expected = ['document_id' => '3', 'title' => 'A', 'store_ids' => [1, 2], 'product_ids' => [1, 2]];
        $documents = new Documents($this->resource);

        self::assertSame($expected, $documents->get(3));
        self::assertSame($expected, $documents->getByLegacyId(8));
    }

    public function testCounterRecordsOneDownloadForToday(): void
    {
        $before = gmdate('Y-m-d');
        (new DownloadCounter($this->resource))->record(4, 1);
        $after = gmdate('Y-m-d');

        [, $table, $data, $fields] = $this->connection->log[0];
        self::assertSame('furman_document_download', $table);
        self::assertContains($data['day'], [$before, $after]);
        self::assertSame(1, $data['downloads']);
        self::assertSame('downloads + 1', (string)$fields['downloads']);
    }

    public function testCounterAdds(): void
    {
        (new DownloadCounter($this->resource))->add(4, 1, '2026-01-02', 3);

        [, $table, $data, $fields] = $this->connection->log[0];
        self::assertSame('furman_document_download', $table);
        self::assertSame(['document_id' => 4, 'store_id' => 1, 'day' => '2026-01-02', 'downloads' => 3], $data);
        self::assertSame('downloads + 3', (string)$fields['downloads']);
    }
}
