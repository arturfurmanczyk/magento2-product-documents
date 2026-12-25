<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Block\Product;

use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\LanguageSelector;
use Furman\ProductDocuments\Model\ResourceModel\Documents as DocumentResource;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

class Documents extends Template implements IdentityInterface
{
    private ?array $documents = null;
    private ?array $childIds = null;

    public function __construct(
        Context $context,
        private readonly Registry $registry,
        private readonly DocumentResource $repository,
        private readonly LanguageSelector $languageSelector,
        private readonly Config $config,
        private readonly ResolverInterface $localeResolver,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getDocuments(): array
    {
        if ($this->documents !== null) {
            return $this->documents;
        }

        $product = $this->getProduct();
        $storeId = $this->getStoreId();
        if ($product === null || !$this->config->isEnabled($storeId)) {
            return $this->documents = [];
        }

        return $this->documents = $this->languageSelector->select(
            $this->repository->getForProduct((int)$product->getId(), $storeId, $this->getChildIds()),
            $this->config->getStoreLanguage($storeId),
            $this->config->showOtherLanguages($storeId),
            $this->config->getFallbackLanguages($storeId),
            array_map('strval', array_keys($this->config->getDocumentTypes()))
        );
    }

    public function getIdentities(): array
    {
        $product = $this->getProduct();

        if ($product === null) {
            return [];
        }

        return array_map(
            static fn (int $id): string => Product::CACHE_TAG . '_' . $id,
            array_merge([(int)$product->getId()], $this->getChildIds())
        );
    }

    public function getDownloadUrl(array $document): string
    {
        return $this->getUrl('productdocuments/file/download', ['id' => (int)$document['document_id']]);
    }

    public function getTypeLabel(string $type): string
    {
        return (string)__($this->config->getTypeLabel($type));
    }

    public function getLanguageName(string $code): string
    {
        $name = (string)\Locale::getDisplayLanguage($code, $this->localeResolver->getLocale());

        // Intl returns the code itself for languages it does not know.
        return $name === '' || strcasecmp($name, $code) === 0 ? strtoupper($code) : $name;
    }

    public function getIssueDate(string $date): string
    {
        // A calendar date: keep UTC so the store time zone cannot shift the day.
        return $this->formatDate($date, \IntlDateFormatter::MEDIUM, false, 'UTC');
    }

    public function showFileSize(): bool
    {
        return $this->config->showFileSize($this->getStoreId());
    }

    public function getFileSizeLabel(int $bytes): string
    {
        if ($bytes < 1048576) {
            return max(1, (int)round($bytes / 1024)) . ' KB';
        }

        return $this->formatDecimal($bytes / 1048576) . ' MB';
    }

    private function formatDecimal(float $value): string
    {
        if (class_exists(\NumberFormatter::class)) {
            try {
                $formatter = new \NumberFormatter((string)$this->localeResolver->getLocale(), \NumberFormatter::DECIMAL);
                $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 1);
                $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 1);
                $formatted = $formatter->format($value);
                if ($formatted !== false) {
                    return $formatted;
                }
            } catch (\Throwable $e) {
                // An unusable locale: use the plain format below.
            }
        }

        return number_format($value, 1);
    }

    protected function _prepareLayout()
    {
        $this->setData('title', (string)__($this->config->getTitle($this->getStoreId())));

        return parent::_prepareLayout();
    }

    protected function _toHtml()
    {
        return $this->getDocuments() ? parent::_toHtml() : '';
    }

    private function getProduct(): ?Product
    {
        return $this->registry->registry('product') ?: $this->registry->registry('current_product');
    }

    /**
     * @return int[]
     */
    private function getChildIds(): array
    {
        $product = $this->getProduct();
        if ($product === null || $product->getTypeId() !== 'configurable') {
            return [];
        }

        return $this->childIds ??= $this->repository->getChildIds((int)$product->getId());
    }

    private function getStoreId(): int
    {
        return (int)$this->_storeManager->getStore()->getId();
    }
}
