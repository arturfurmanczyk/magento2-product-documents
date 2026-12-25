<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit;

use Furman\ProductDocuments\Model\DocumentType;
use PHPUnit\Framework\TestCase;

final class DocumentTypeTest extends TestCase
{
    public function testOptionsListAllTypesWithLabels(): void
    {
        self::assertSame([
            'sds' => 'Safety data sheet',
            'label' => 'Label',
            'manual' => 'Instructions',
            'other' => 'Other',
        ], DocumentType::options());
    }
}
