<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model;

class SkuList
{
    /**
     * @return string[]
     */
    public static function parse(string $text): array
    {
        $result = [];
        foreach (preg_split('/[\r\n,;\t]+/', $text) ?: [] as $sku) {
            $sku = trim($sku);
            if ($sku === '') {
                continue;
            }

            $key = function_exists('mb_strtolower') ? mb_strtolower($sku, 'UTF-8') : strtolower($sku);
            $result[$key] ??= $sku;
        }

        return array_values($result);
    }
}
