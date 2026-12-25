<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model;

use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Validates and saves the admin document form.
 */
class SaveDocument
{
    private const MAX_TITLE_LENGTH = 255;
    private const MAX_VERSION_LENGTH = 32;

    private readonly \Closure $isUploadedFile;

    /**
     * @param callable|null $isUploadedFile replaces is_uploaded_file() in tests
     */
    public function __construct(
        private readonly Documents $documents,
        private readonly Storage $storage,
        private readonly PdfValidator $pdfValidator,
        private readonly Config $config,
        private readonly ManagerInterface $eventManager,
        ?callable $isUploadedFile = null
    ) {
        $this->isUploadedFile = \Closure::fromCallable($isUploadedFile ?? 'is_uploaded_file');
    }

    /**
     * @param array $post form fields
     * @param array|null $uploadedFile the entry $_FILES['file']
     * @return array{id:int, warnings:string[]}
     * @throws LocalizedException
     */
    public function execute(array $post, ?array $uploadedFile): array
    {
        $current = $this->loadCurrent($this->text($post, 'document_id'));
        $data = $this->validateFields($post, $current);
        $storeIds = $this->storeIds($post['store_ids'] ?? []);
        if (!$storeIds) {
            throw new LocalizedException(__('Please select at least one store view.'));
        }

        $hasFile = $uploadedFile !== null
            && ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($hasFile) {
            $this->validateUpload($uploadedFile);
            $data['file_name'] = FileName::sanitize($uploadedFile['name']);
        } elseif ($current === null) {
            throw new LocalizedException(__('Please choose a PDF file.'));
        }

        $data['title'] = $this->title(
            $this->text($post, 'title'),
            (string)($data['file_name'] ?? $current['file_name'] ?? '')
        );

        $warnings = [];
        $productIds = null;
        if (isset($post['skus'])) {
            [$productIds, $unknown] = $this->resolveSkus($this->text($post, 'skus'));
            if ($unknown) {
                $warnings[] = (string)__('Unknown SKUs: %1', implode(', ', $unknown));
            }
        }

        // Stored last: files are never deleted, so a rejected form must not leave one behind.
        if ($hasFile) {
            $stored = $this->storage->store($uploadedFile['tmp_name']);
            $data['file_path'] = $stored['path'];
            $data['file_size'] = $stored['size'];
            $data['sha256'] = $stored['sha256'];
        }
        if ($current !== null) {
            $data['document_id'] = (int)$current['document_id'];
        }

        $id = $this->documents->save($data, $storeIds, $productIds);

        $affected = array_merge($current['product_ids'] ?? [], $productIds ?? []);
        $this->eventManager->dispatch(
            'clean_cache_by_tags',
            ['object' => new ProductCacheTags(array_values(array_unique($affected)))]
        );

        return ['id' => $id, 'warnings' => $warnings];
    }

    private function loadCurrent(string $id): ?array
    {
        if ($id === '') {
            return null;
        }

        $document = preg_match('/^[0-9]+\z/', $id) === 1 ? $this->documents->get((int)$id) : null;
        if ($document === null) {
            throw new LocalizedException(__('This document no longer exists.'));
        }

        return $document;
    }

    private function validateFields(array $post, ?array $current): array
    {
        $type = $this->text($post, 'type');
        // A document may keep a type or language that has since been removed from the configuration.
        if (!isset($this->config->getDocumentTypes()[$type]) && $type !== (string)($current['type'] ?? '')) {
            throw new LocalizedException(__('Please choose a valid document type.'));
        }

        $language = $this->text($post, 'language');
        if (preg_match('/^[a-z]{2}\z/', $language) !== 1) {
            throw new LocalizedException(__('The language must be a two-letter lower-case code.'));
        }
        $languages = $this->config->getLanguages();
        if ($languages && !in_array($language, $languages, true) && $language !== (string)($current['language'] ?? '')) {
            throw new LocalizedException(__('Please choose one of the configured languages.'));
        }

        $version = $this->text($post, 'version');
        if (mb_strlen($version, 'UTF-8') > self::MAX_VERSION_LENGTH) {
            throw new LocalizedException(__('The version is too long.'));
        }

        $issueDate = $this->text($post, 'issue_date');
        if ($issueDate !== '' && !$this->isDate($issueDate)) {
            throw new LocalizedException(__('The issue date must have the format yyyy-MM-dd.'));
        }

        $sortOrder = $this->text($post, 'sort_order');
        if ($sortOrder !== '' && preg_match('/^-?[0-9]{1,9}\z/', $sortOrder) !== 1) {
            throw new LocalizedException(__('The sort order must be a whole number.'));
        }

        return [
            'type' => $type,
            'language' => $language,
            'version' => $version === '' ? null : $version,
            'issue_date' => $issueDate === '' ? null : $issueDate,
            'is_active' => empty($post['is_active']) ? 0 : 1,
            'sort_order' => (int)$sortOrder,
        ];
    }

    private function validateUpload(array $file): void
    {
        $error = $file['error'];
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new LocalizedException(__('The file is too large.'));
        }

        $path = $file['tmp_name'] ?? null;
        $name = $file['name'] ?? null;
        if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_string($name) || !($this->isUploadedFile)($path)) {
            throw new LocalizedException(__('The file upload failed.'));
        }

        $message = $this->pdfValidator->validate($path, $name, $this->config->getMaxSizeBytes());
        if ($message !== null) {
            throw new LocalizedException(__($message));
        }
    }

    private function title(string $title, string $fileName): string
    {
        if ($title === '') {
            $title = (string)preg_replace('/\.pdf\z/i', '', $fileName);
        }
        if ($title === '') {
            throw new LocalizedException(__('The title is required.'));
        }
        if (mb_strlen($title, 'UTF-8') > self::MAX_TITLE_LENGTH) {
            throw new LocalizedException(__('The title is too long.'));
        }

        return $title;
    }

    /**
     * @return array{0:int[], 1:string[]} product ids and unknown SKUs
     */
    private function resolveSkus(string $text): array
    {
        $skus = SkuList::parse($text);
        $found = $this->documents->getProductIdsBySkus($skus);

        // The database compares SKUs without case; numeric SKUs come back as integer keys.
        $known = [];
        foreach (array_keys($found) as $sku) {
            $known[mb_strtolower((string)$sku, 'UTF-8')] = true;
        }
        $unknown = array_filter(
            $skus,
            static fn (string $sku): bool => !isset($known[mb_strtolower($sku, 'UTF-8')])
        );

        return [array_values($found), array_values($unknown)];
    }

    /**
     * @return int[]
     */
    private function storeIds(mixed $values): array
    {
        $ids = [];
        foreach ((array)$values as $value) {
            if ((is_string($value) || is_int($value)) && preg_match('/^[0-9]+\z/', (string)$value) === 1) {
                $ids[] = (int)$value;
            }
        }

        // 0 means all store views, so any other selection is redundant.
        return in_array(0, $ids, true) ? [0] : $ids;
    }

    private function isDate(string $date): bool
    {
        return preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $match) === 1
            && checkdate((int)$match[2], (int)$match[3], (int)$match[1]);
    }

    private function text(array $post, string $key): string
    {
        $value = $post[$key] ?? '';

        return is_scalar($value) ? trim((string)$value) : '';
    }
}
