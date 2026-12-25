<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model;

use Furman\ProductDocuments\Model\LanguageSelector;
use PHPUnit\Framework\TestCase;

class LanguageSelectorTest extends TestCase
{
    private function doc(int $id, string $type, string $language): array
    {
        return ['document_id' => $id, 'type' => $type, 'language' => $language, 'sort_order' => 0, 'title' => 't'];
    }

    private function select(bool $showOther, array $fallback): array
    {
        $documents = [
            $this->doc(1, 'manual', 'en'),
            $this->doc(2, 'manual', 'de'),
            $this->doc(3, 'sds', 'pl'),
            $this->doc(4, 'sds', 'en'),
        ];

        $result = (new LanguageSelector())->select($documents, 'pl', $showOther, $fallback);

        return array_map(static fn (array $d): array => [$d['document_id'], $d['is_fallback']], $result);
    }

    public function testSelect(): void
    {
        self::assertSame([[3, false]], $this->select(false, ['en']));
        self::assertSame([[3, false], [1, true]], $this->select(true, ['fr', 'en']));
        self::assertSame([[3, false], [2, true]], $this->select(true, []));
    }
}
