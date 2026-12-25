<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;

class Config
{
    public const PATH_ENABLED = 'furman_documents/general/enabled';
    public const PATH_TITLE = 'furman_documents/general/title';
    public const PATH_SHOW_FILE_SIZE = 'furman_documents/general/show_file_size';
    public const PATH_SHOW_OTHER_LANGUAGES = 'furman_documents/general/show_other_languages';
    public const PATH_FALLBACK_LANGUAGES = 'furman_documents/general/fallback_languages';
    public const PATH_MAX_SIZE_MB = 'furman_documents/general/max_size_mb';
    public const PATH_TYPES = 'furman_documents/general/types';
    public const PATH_LANGUAGES = 'furman_documents/general/languages';
    public const PATH_LEGACY_URLS = 'furman_documents/general/legacy_urls';
    public const PATH_REPORT_REQUIRED_TYPE = 'furman_documents/report/required_type';
    public const PATH_REPORT_LANGUAGES = 'furman_documents/report/languages';
    public const PATH_REPORT_MONTHS = 'furman_documents/report/months';
    public const PATH_REPORT_IGNORED_SKUS = 'furman_documents/report/ignored_skus';

    private const PATH_STORE_LOCALE = 'general/locale/code';
    private const SCOPE_STORE = 'store';
    private const SCOPE_DEFAULT = 'default';
    private const DEFAULT_LANGUAGE = 'en';
    private const DEFAULT_MAX_SIZE_MB = 25;
    // The whole file is held in memory on upload and on every download.
    private const MAX_SIZE_MB_CAP = 50;
    // The length of the "type" column.
    private const TYPE_CODE = '/^[a-z0-9_-]{1,16}\z/';
    private const LANGUAGE_CODE = '/^[a-z]{2}\z/';
    private const DEFAULT_REPORT_MONTHS = 12;
    private const BYTES_PER_MB = 1048576;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return (bool) $this->storeValue(self::PATH_ENABLED, $storeId);
    }

    public function getTitle(?int $storeId = null): string
    {
        return (string) $this->storeValue(self::PATH_TITLE, $storeId);
    }

    public function showFileSize(?int $storeId = null): bool
    {
        return (bool) $this->storeValue(self::PATH_SHOW_FILE_SIZE, $storeId);
    }

    public function showOtherLanguages(?int $storeId = null): bool
    {
        return (bool) $this->storeValue(self::PATH_SHOW_OTHER_LANGUAGES, $storeId);
    }

    /**
     * @return string[]
     */
    public function getFallbackLanguages(?int $storeId = null): array
    {
        return $this->splitList(
            (string) $this->storeValue(self::PATH_FALLBACK_LANGUAGES, $storeId),
            true
        );
    }

    /**
     * Two-letter lower-case language of the store locale (e.g. "pl" for "pl_PL").
     */
    public function getStoreLanguage(?int $storeId = null): string
    {
        $code = trim((string) $this->storeValue(self::PATH_STORE_LOCALE, $storeId));
        $language = strtolower(substr($code, 0, 2));

        return $language !== '' ? $language : self::DEFAULT_LANGUAGE;
    }

    public function getMaxSizeBytes(): int
    {
        $megabytes = (int) $this->defaultValue(self::PATH_MAX_SIZE_MB);
        if ($megabytes < 1) {
            $megabytes = self::DEFAULT_MAX_SIZE_MB;
        }

        return min($megabytes, self::MAX_SIZE_MB_CAP) * self::BYTES_PER_MB;
    }

    /**
     * Whether download links of Mageplaza_ProductAttachments are answered.
     */
    public function areLegacyUrlsEnabled(?int $storeId = null): bool
    {
        return (bool) $this->storeValue(self::PATH_LEGACY_URLS, $storeId);
    }

    /**
     * Configured types, one "code|Label" per line; the built-in ones when nothing valid is set.
     *
     * @return array<string, string> code => English label, in display order
     */
    public function getDocumentTypes(): array
    {
        $types = [];
        foreach (preg_split('/[\r\n]+/', (string) $this->defaultValue(self::PATH_TYPES)) ?: [] as $line) {
            [$code, $label] = array_map('trim', explode('|', $line, 2)) + [1 => ''];
            if (preg_match(self::TYPE_CODE, $code) === 1 && $label !== '') {
                $types[$code] = $label;
            }
        }

        return $types ?: DocumentType::options();
    }

    /**
     * Untranslated label; a type that is no longer configured keeps its built-in label or its code.
     */
    public function getTypeLabel(string $code): string
    {
        return $this->getDocumentTypes()[$code] ?? DocumentType::options()[$code] ?? $code;
    }

    /**
     * Languages a document may have; the store view languages when not configured.
     *
     * @return string[]
     */
    public function getLanguages(): array
    {
        return $this->languageList(self::PATH_LANGUAGES);
    }

    /**
     * @return string[]
     */
    public function getReportLanguages(): array
    {
        return $this->languageList(self::PATH_REPORT_LANGUAGES);
    }

    /**
     * The type every sold product is expected to have.
     */
    public function getReportType(): string
    {
        $code = trim((string) $this->defaultValue(self::PATH_REPORT_REQUIRED_TYPE));

        return $code !== '' ? $code : DocumentType::SDS;
    }

    public function getReportMonths(): int
    {
        $months = (int) $this->defaultValue(self::PATH_REPORT_MONTHS);

        return $months >= 1 ? $months : self::DEFAULT_REPORT_MONTHS;
    }

    /**
     * @return string[]
     */
    public function getIgnoredSkus(): array
    {
        return $this->splitList((string) $this->defaultValue(self::PATH_REPORT_IGNORED_SKUS));
    }

    /**
     * @return string[]
     */
    private function languageList(string $path): array
    {
        $languages = $this->splitList((string) $this->defaultValue($path), true);
        if (!$languages) {
            foreach ($this->storeManager->getStores() as $store) {
                $languages[] = $this->getStoreLanguage((int) $store->getId());
            }
            $languages = array_unique($languages);
            sort($languages, SORT_STRING);
        }

        return array_values(preg_grep(self::LANGUAGE_CODE, $languages) ?: []);
    }

    private function storeValue(string $path, ?int $storeId): mixed
    {
        return $this->scopeConfig->getValue($path, self::SCOPE_STORE, $storeId);
    }

    private function defaultValue(string $path): mixed
    {
        return $this->scopeConfig->getValue($path, self::SCOPE_DEFAULT);
    }

    /**
     * Splits on new lines and commas, trims, removes empty and duplicate items.
     *
     * @return string[]
     */
    private function splitList(string $raw, bool $lowerCase = false): array
    {
        $items = array_map('trim', preg_split('/[\r\n,]+/', $raw) ?: []);
        if ($lowerCase) {
            $items = array_map('strtolower', $items);
        }

        return array_values(array_unique(
            array_filter($items, static fn (string $item): bool => $item !== '')
        ));
    }
}
