<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model\Report;

use Furman\ProductDocuments\Model\DocumentType;
class MissingCalculator
{
    /**
     * Returns one row per sold SKU (not ignored) that lacks an active document of the required type
     * in at least one of the languages.
     *
     * @param array<int, array{sku: string, product_id: int|string, name: ?string, qty: mixed}> $sold
     * @param array<int, array{product_id: int|string, language: string, type: string, is_active: mixed}> $documents
     * @param string[] $languages
     * @param string[] $ignoredSkus
     * @return array<int, array{sku: string, name: ?string, qty: mixed, present: string[], missing: string[], other_documents: bool}>
     */
    public function calculate(
        array $sold,
        array $documents,
        array $languages,
        array $ignoredSkus,
        string $requiredType = DocumentType::SDS
    ): array {
        $requiredType = $this->normalize($requiredType);
        $languages = $this->normalizeList($languages);
        $ignored = array_flip($this->normalizeList($ignoredSkus));

        $sdsLanguages = [];
        $otherDocuments = [];
        foreach ($documents as $document) {
            if (empty($document['is_active'])) {
                continue;
            }

            $productId = (int) $document['product_id'];
            if ($this->normalize((string) $document['type']) === $requiredType) {
                $sdsLanguages[$productId][$this->normalize((string) $document['language'])] = true;
            } else {
                $otherDocuments[$productId] = true;
            }
        }

        $rows = [];
        foreach ($sold as $item) {
            $sku = (string) $item['sku'];
            if (isset($ignored[$this->normalize($sku)])) {
                continue;
            }

            $productId = (int) $item['product_id'];
            $present = [];
            $missing = [];
            foreach ($languages as $language) {
                if (isset($sdsLanguages[$productId][$language])) {
                    $present[] = $language;
                } else {
                    $missing[] = $language;
                }
            }

            if ($missing === []) {
                continue;
            }

            $rows[] = [
                'sku' => $sku,
                'name' => $item['name'] ?? null,
                'qty' => $item['qty'],
                'present' => $present,
                'missing' => $missing,
                'other_documents' => isset($otherDocuments[$productId]),
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            $byQty = (float) $b['qty'] <=> (float) $a['qty'];

            return $byQty !== 0 ? $byQty : strcmp($a['sku'], $b['sku']);
        });

        return $rows;
    }

    private function normalize(string $value): string
    {
        return strtolower(trim($value));
    }

    /**
     * @param string[] $values
     * @return string[]
     */
    private function normalizeList(array $values): array
    {
        $normalized = array_map(fn (string $value): string => $this->normalize($value), $values);

        return array_values(array_unique(array_filter($normalized, static fn (string $value): bool => $value !== '')));
    }
}
