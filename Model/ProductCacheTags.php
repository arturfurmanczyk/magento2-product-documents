<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model;

use Magento\Framework\DataObject\IdentityInterface;

/**
 * Cache tags of the products whose documents changed.
 */
class ProductCacheTags implements IdentityInterface
{
    /**
     * @param int[] $productIds
     */
    public function __construct(private readonly array $productIds)
    {
    }

    public function getIdentities(): array
    {
        $tags = [];
        foreach (array_unique(array_map('intval', $this->productIds)) as $id) {
            $tags[] = 'catalog_product_' . $id;
            // Magento's own product tag, used by the storefront block and the full page cache.
            $tags[] = 'cat_p_' . $id;
        }

        return $tags;
    }
}
