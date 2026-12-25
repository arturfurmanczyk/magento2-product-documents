<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model\Report;

use Furman\ProductDocuments\Model\Report\MissingCalculator;
use PHPUnit\Framework\TestCase;

final class MissingCalculatorTest extends TestCase
{
    public function testListsSoldSkusMissingALanguageSortedByQtyThenSku(): void
    {
        $sold = [
            ['sku' => 'B', 'product_id' => 2, 'name' => 'Second', 'qty' => 1],
            ['sku' => 'A', 'product_id' => 1, 'name' => 'First', 'qty' => 5],
            ['sku' => 'C', 'product_id' => 3, 'name' => 'Third', 'qty' => 1],
        ];
        $documents = [
            ['product_id' => 1, 'language' => 'pl', 'type' => 'sds', 'is_active' => 1],
            ['product_id' => 2, 'language' => 'pl', 'type' => 'sds', 'is_active' => 1],
            ['product_id' => 3, 'language' => 'pl', 'type' => 'sds', 'is_active' => 1],
            ['product_id' => 3, 'language' => 'en', 'type' => 'sds', 'is_active' => 1],
        ];

        $rows = (new MissingCalculator())->calculate($sold, $documents, ['pl', 'en'], []);

        self::assertSame([
            ['sku' => 'A', 'name' => 'First', 'qty' => 5, 'present' => ['pl'], 'missing' => ['en'], 'other_documents' => false],
            ['sku' => 'B', 'name' => 'Second', 'qty' => 1, 'present' => ['pl'], 'missing' => ['en'], 'other_documents' => false],
        ], $rows);
    }

    public function testInactiveDocumentsDoNotCountAndIgnoredSkusAreSkipped(): void
    {
        $sold = [
            ['sku' => 'Ign', 'product_id' => 3, 'name' => 'X', 'qty' => 2],
            ['sku' => 'C', 'product_id' => 4, 'name' => 'Y', 'qty' => 1],
        ];
        $documents = [
            ['product_id' => 4, 'language' => 'pl', 'type' => 'manual', 'is_active' => 1],
            ['product_id' => 4, 'language' => 'pl', 'type' => 'sds', 'is_active' => 0],
        ];

        $rows = (new MissingCalculator())->calculate($sold, $documents, ['pl', 'en'], ['ign']);

        self::assertSame([
            ['sku' => 'C', 'name' => 'Y', 'qty' => 1, 'present' => [], 'missing' => ['pl', 'en'], 'other_documents' => true],
        ], $rows);
    }
}
