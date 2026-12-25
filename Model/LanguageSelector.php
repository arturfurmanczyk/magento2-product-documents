<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model;

class LanguageSelector
{
    public function select(
        array $documents,
        string $storeLanguage,
        bool $showOther,
        array $fallback,
        array $typeOrder = []
    ): array
    {
        $grouped = [];
        foreach ($documents as $document) {
            $grouped[(string)$document['type']][strtolower((string)$document['language'])][] = $document;
        }

        $storeLanguage = strtolower($storeLanguage);
        $result = [];
        foreach ($grouped as $languages) {
            if (isset($languages[$storeLanguage])) {
                $language = $storeLanguage;
                $isFallback = false;
            } elseif ($showOther) {
                $language = $this->pickFallback($languages, $fallback);
                $isFallback = true;
            } else {
                continue;
            }

            foreach ($languages[$language] as $document) {
                $document['is_fallback'] = $isFallback;
                $result[] = $document;
            }
        }

        $order = array_flip($typeOrder ?: array_keys(DocumentType::options()));
        usort($result, static function (array $a, array $b) use ($order): int {
            $last = count($order);

            return [$order[$a['type']] ?? $last, (int)$a['sort_order']]
                <=> [$order[$b['type']] ?? $last, (int)$b['sort_order']]
                ?: strcasecmp((string)$a['title'], (string)$b['title'])
                ?: (int)$a['document_id'] <=> (int)$b['document_id'];
        });

        return $result;
    }

    private function pickFallback(array $languages, array $fallback): string
    {
        foreach ($fallback as $candidate) {
            $candidate = strtolower(trim((string)$candidate));
            if (isset($languages[$candidate])) {
                return $candidate;
            }
        }

        $available = array_map('strval', array_keys($languages));
        sort($available, SORT_STRING);

        return $available[0];
    }
}
