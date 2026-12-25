<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model;

use Furman\ProductDocuments\Model\ResourceModel\Documents;

/**
 * Decides which document, if any, a download request may receive.
 */
class DownloadResolver
{
    private const LEGACY_ROUTE = 'mpattachments';

    public function __construct(
        private readonly Documents $documents,
        private readonly Config $config,
        private readonly Storage $storage
    ) {
    }

    public function resolve(string $routeName, mixed $id, int $storeId): ?array
    {
        if ((!is_string($id) && !is_int($id)) || preg_match('/^[0-9]+\z/', (string)$id) !== 1) {
            return null;
        }
        if (!$this->config->isEnabled($storeId)
            || ($routeName === self::LEGACY_ROUTE && !$this->config->areLegacyUrlsEnabled($storeId))
        ) {
            return null;
        }

        $document = $routeName === self::LEGACY_ROUTE
            ? $this->documents->getByLegacyId((int)$id)
            : $this->documents->get((int)$id);

        if ($document === null
            || !$this->documents->isAvailableInStore($document, $storeId)
            || !$this->storage->exists((string)$document['file_path'])
        ) {
            return null;
        }

        return $document;
    }
}
