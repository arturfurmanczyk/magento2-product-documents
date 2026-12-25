<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model\Import;

use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\DocumentType;
use Furman\ProductDocuments\Model\FileName;
use Furman\ProductDocuments\Model\PdfValidator;
use Furman\ProductDocuments\Model\ProductCacheTags;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Furman\ProductDocuments\Model\ResourceModel\DownloadCounter;
use Furman\ProductDocuments\Model\Storage;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Event\ManagerInterface;

/**
 * Moves the data of Mageplaza_ProductAttachments into the module. Safe to repeat.
 */
class Importer
{
    private const MAX_TITLE_LENGTH = 255;
    private const LINK_TYPE = 1;
    // These limit who may download the file; "is_grid" only changes where Mageplaza listed it.
    private const ACCESS_RESTRICTIONS = ['customer_login', 'is_buyer'];
    private const SETTINGS = [
        'productattachments/general/enabled' => Config::PATH_ENABLED,
        'productattachments/general/title' => Config::PATH_TITLE,
    ];

    public function __construct(
        private readonly LegacySource $source,
        private readonly SourceFiles $sourceFiles,
        private readonly Documents $documents,
        private readonly Storage $storage,
        private readonly PdfValidator $pdfValidator,
        private readonly Config $config,
        private readonly DownloadCounter $downloadCounter,
        private readonly WriterInterface $configWriter,
        private readonly ManagerInterface $eventManager
    ) {
    }

    /**
     * In a dry run nothing is written and the report describes what would happen.
     *
     * @return array{imported:int, skipped:int, actions:string[], errors:string[], warnings:string[]}
     */
    public function run(bool $dryRun, string $language, string $type): array
    {
        $report = ['imported' => 0, 'skipped' => 0, 'actions' => [], 'errors' => [], 'warnings' => []];

        if (preg_match('/^[a-z]{2}\z/', $language) !== 1) {
            $report['errors'][] = 'The language must be a two-letter lower-case code.';
        }
        $languages = $this->config->getLanguages();
        if (!$report['errors'] && $languages && !in_array($language, $languages, true)) {
            $report['errors'][] = (string)__('Please choose one of the configured languages.');
        }
        if (!isset($this->config->getDocumentTypes()[$type])) {
            $report['errors'][] = 'Unknown document type: ' . $type;
        }
        if (!$report['errors'] && !$this->source->isAvailable()) {
            $report['errors'][] = (string)__('The Mageplaza tables were not found, nothing to import.');
        }
        if ($report['errors']) {
            return $report;
        }

        $storeIds = $this->source->getStoreIds();
        $affected = [];
        foreach ($this->source->getFiles() as $row) {
            $fileId = (int)$row['file_id'];
            try {
                $productIds = $this->importFile($row, $dryRun, $language, $type, $storeIds, $report);
                array_push($affected, ...$productIds);
            } catch (\Throwable $e) {
                $report['errors'][] = 'File ' . $fileId . ': ' . $e->getMessage();
            }
        }

        if (!$dryRun && $affected) {
            $this->eventManager->dispatch(
                'clean_cache_by_tags',
                ['object' => new ProductCacheTags(array_values(array_unique($affected)))]
            );
        }

        $this->importSettings($dryRun, $report);
        if ($report['imported']) {
            // Imported documents keep their old ids, so the old links can be answered.
            if (!$dryRun) {
                $this->configWriter->save(Config::PATH_LEGACY_URLS, '1');
            }
            $report['actions'][] = (string)($dryRun
                ? __('The old download links would be turned on.')
                : __('The old download links were turned on.'));
        }

        return $report;
    }

    /**
     * @return int[] ids of the products that received the document
     */
    private function importFile(
        array $row,
        bool $dryRun,
        string $language,
        string $type,
        array $existingStoreIds,
        array &$report
    ): array {
        $fileId = (int)$row['file_id'];
        $prefix = 'File ' . $fileId . ': ';

        if ($this->documents->getByLegacyId($fileId) !== null) {
            $report['skipped']++;
            return [];
        }
        if ((int)($row['type'] ?? 0) === self::LINK_TYPE) {
            $report['errors'][] = $prefix . 'Links cannot be imported.';
            return [];
        }

        $filePath = (string)($row['file_path'] ?? '');
        $size = $this->sourceFiles->size($filePath);
        if ($size === null) {
            $report['errors'][] = $prefix . 'The source file is missing or its path is invalid: ' . $filePath;
            return [];
        }
        $sourceName = basename($filePath);
        $maxBytes = $this->config->getMaxSizeBytes();
        // Checked before reading: the whole file is held in memory.
        $content = $size > $maxBytes ? null : $this->sourceFiles->read($filePath);
        $message = $content === null
            ? 'The file is too large.'
            : $this->pdfValidator->validateContent($content, $sourceName, $maxBytes);
        if ($message !== null) {
            $report['errors'][] = $prefix . $message;
            return [];
        }

        $name = trim((string)($row['name'] ?? ''));
        $fileName = FileName::sanitize($name !== '' ? $name : $sourceName);
        $title = trim((string)($row['label'] ?? '')) ?: ($name ?: $fileName);
        $isActive = (int)($row['status'] ?? 0) === 1 ? 1 : 0;

        $listed = $this->parseIds((string)($row['store_ids'] ?? ''));
        $storeIds = array_values(array_intersect($listed, $existingStoreIds));
        if (!$listed) {
            $isActive = 0;
            $report['warnings'][] = $prefix . __('No store view is set, the document is imported as inactive.');
        } elseif (count($storeIds) < count($listed)) {
            $report['warnings'][] = $prefix . 'Store views that no longer exist were left out.';
            if (!$storeIds) {
                $isActive = 0;
                $report['warnings'][] = $prefix . 'No store view is left, the document is imported as inactive.';
            }
        }

        if ((int)($row['is_grid'] ?? 0) === 1) {
            $report['warnings'][] = $prefix . __('The restriction "%1" is not carried over.', 'is_grid');
        }
        $restrictions = array_values(array_filter(
            self::ACCESS_RESTRICTIONS,
            static fn (string $flag): bool => (int)($row[$flag] ?? 0) === 1
        ));
        if ($this->isLimitedToGroups((string)($row['customer_group'] ?? ''))) {
            $restrictions[] = 'customer_group';
        }
        foreach ($restrictions as $flag) {
            // Every document of this module is public, so a restricted file must not go live by itself.
            $isActive = 0;
            $report['warnings'][] = $prefix
                . __('The restriction "%1" is not carried over, the document is imported as inactive.', $flag);
        }
        if ($this->hasChildConditions((string)($row['conditions_serialized'] ?? ''))) {
            $report['warnings'][] = $prefix
                . __('Conditional product assignments are not carried over, assign the products by hand.');
        }

        $productIds = $this->source->getProductIds($fileId);
        $productIds = $productIds
            ? array_map('intval', array_keys($this->documents->getSkusByProductIds($productIds)))
            : [];
        $downloads = $this->downloads($fileId);

        if (!$dryRun) {
            $stored = $this->storage->storeContent($content);
            // One transaction: a document without its download counts would be skipped on the next run.
            $work = function () use (
                $stored,
                $title,
                $type,
                $language,
                $fileName,
                $isActive,
                $row,
                $fileId,
                $storeIds,
                $productIds,
                $downloads
            ): void {
                $documentId = $this->documents->save(
                    [
                        'title' => mb_substr($title, 0, self::MAX_TITLE_LENGTH, 'UTF-8'),
                        'type' => $type,
                        'language' => $language,
                        'file_path' => $stored['path'],
                        'file_name' => $fileName,
                        'file_size' => $stored['size'],
                        'sha256' => $stored['sha256'],
                        'is_active' => $isActive,
                        'sort_order' => (int)($row['priority'] ?? 0),
                        'legacy_id' => $fileId,
                    ],
                    $storeIds,
                    $productIds
                );
                foreach ($downloads as [$storeId, $day, $count]) {
                    $this->downloadCounter->add($documentId, $storeId, $day, $count);
                }
            };
            try {
                $this->documents->transaction($work);
            } catch (\Throwable $e) {
                throw new \RuntimeException(
                    (string)__('The document was not saved, run the import again: %1', $e->getMessage()),
                    0,
                    $e
                );
            }
        }

        $report['imported']++;
        $report['actions'][] = $prefix . ($dryRun ? 'would import' : 'imported') . ' "' . $title . '" ('
            . count($productIds) . ' products, ' . array_sum(array_column($downloads, 2)) . ' downloads).';

        return $productIds;
    }

    /**
     * Mageplaza also showed a file on every product matching these rule conditions.
     * A value that cannot be decoded is reported too.
     */
    private function hasChildConditions(string $serialized): bool
    {
        $serialized = trim($serialized);
        if ($serialized === '') {
            return false;
        }

        $conditions = json_decode($serialized, true);
        if (!is_array($conditions)) {
            // Older rows use the PHP serialisation format.
            $conditions = @unserialize($serialized, ['allowed_classes' => false]);
        }

        return !is_array($conditions) || !empty($conditions['conditions']);
    }

    /**
     * An empty value, "all" or a list with every existing group means no restriction.
     */
    private function isLimitedToGroups(string $value): bool
    {
        $value = trim($value);
        if ($value === '' || strcasecmp($value, 'all') === 0) {
            return false;
        }

        return (bool)array_diff($this->source->getCustomerGroupIds(), $this->parseIds($value));
    }

    /**
     * @return array<int, array{0:int, 1:string, 2:int}> store id, day and number of downloads
     */
    private function downloads(int $fileId): array
    {
        $result = [];
        foreach ($this->source->getDownloads($fileId) as $row) {
            $day = (string)($row['day'] ?? '');
            if ($day === '') {
                continue;
            }
            // The log keeps the store as text; anything unexpected is counted for store 0.
            $storeId = $this->parseIds((string)($row['store_id'] ?? ''))[0] ?? 0;
            $key = $storeId . '|' . $day;
            $result[$key] ??= [$storeId, $day, 0];
            $result[$key][2] += (int)$row['downloads'];
        }

        return array_values($result);
    }

    /**
     * @return int[]
     */
    private function parseIds(string $list): array
    {
        $ids = [];
        foreach (explode(',', $list) as $value) {
            $value = trim($value);
            if (preg_match('/^[0-9]+\z/', $value) === 1) {
                $ids[] = (int)$value;
            }
        }

        return array_values(array_unique($ids));
    }

    private function importSettings(bool $dryRun, array &$report): void
    {
        foreach ($this->source->getSettings() as $row) {
            $path = self::SETTINGS[$row['path']] ?? null;
            if ($path === null || $row['value'] === null) {
                continue;
            }

            $scope = (string)$row['scope'];
            $scopeId = (int)$row['scope_id'];
            if ($this->source->hasSavedSetting($path, $scope, $scopeId)) {
                $report['actions'][] = (string)__('Kept %1 (%2 %3): a value is already saved.', $path, $scope, $scopeId);
                continue;
            }
            if (!$dryRun) {
                $this->configWriter->save($path, (string)$row['value'], $scope, $scopeId);
            }
            $report['actions'][] = ($dryRun ? 'Would set ' : 'Set ') . $path . ' = "' . $row['value']
                . '" (' . $scope . ' ' . $scopeId . ').';
        }
    }
}
