<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model\Report;

use Furman\ProductDocuments\Model\Report\DocumentRows;
use Furman\ProductDocuments\Model\Report\MissingCalculator;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\TestCase;

class DocumentRowsTest extends TestCase
{
    public function testADocumentOfTheRequiredTypeOfAParentCoversItsChild(): void
    {
        $connection = new class {
            private int $call = 0;

            public function select(): object
            {
                return new class {
                    public function __call(string $name, array $arguments): static
                    {
                        return $this;
                    }
                };
            }

            public function fetchAll(object $select): array
            {
                // First the parent links, then the documents.
                return ++$this->call === 1
                    ? [['child_id' => '11', 'parent_id' => '20']]
                    : [
                        ['product_id' => '20', 'language' => 'pl', 'type' => 'cert', 'is_active' => '1'],
                        ['product_id' => '20', 'language' => 'pl', 'type' => 'label', 'is_active' => '1'],
                    ];
            }
        };
        $resource = new class ($connection) extends ResourceConnection {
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

        $rows = (new DocumentRows($resource))->fetch([11], 'cert');

        self::assertSame([['product_id' => 11, 'language' => 'pl', 'type' => 'cert', 'is_active' => 1]], $rows);
        $sold = [['sku' => 'A-1', 'product_id' => 11, 'name' => 'A', 'qty' => 1.0]];
        self::assertSame([], (new MissingCalculator())->calculate($sold, $rows, ['pl'], [], 'cert'));
        self::assertCount(1, (new MissingCalculator())->calculate($sold, $rows, ['pl'], []));
    }
}
