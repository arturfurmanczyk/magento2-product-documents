<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit;

use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\DocumentType;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    /**
     * @param array<string, mixed> $values path => raw config value
     */
    private function config(array $values, array $storeLocales = []): Config
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, $scope = null, $storeId = null): mixed => $path === 'general/locale/code'
                ? ($storeLocales[$storeId] ?? $values[$path] ?? null)
                : ($values[$path] ?? null)
        );

        $stores = [];
        foreach (array_keys($storeLocales) as $id) {
            $stores[] = new class ($id) {
                public function __construct(private readonly int $id)
                {
                }

                public function getId(): int
                {
                    return $this->id;
                }
            };
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        return new Config($scopeConfig, $storeManager);
    }

    public function testIsEnabledReadsValue(): void
    {
        self::assertTrue($this->config([Config::PATH_ENABLED => '1'])->isEnabled());
        self::assertFalse($this->config([Config::PATH_ENABLED => '0'])->isEnabled());
        self::assertFalse($this->config([])->isEnabled());
    }

    public function testTitleAndFlags(): void
    {
        $config = $this->config([
            Config::PATH_TITLE => 'Karty',
            Config::PATH_SHOW_FILE_SIZE => '0',
            Config::PATH_SHOW_OTHER_LANGUAGES => '1',
        ]);

        self::assertSame('Karty', $config->getTitle(3));
        self::assertFalse($config->showFileSize());
        self::assertTrue($config->showOtherLanguages());
    }

    public function testFallbackLanguagesAreNormalised(): void
    {
        $config = $this->config([Config::PATH_FALLBACK_LANGUAGES => ' EN, pl ,,en,PL ']);

        self::assertSame(['en', 'pl'], $config->getFallbackLanguages());
    }

    public function testStoreLanguageComesFromLocale(): void
    {
        self::assertSame('pl', $this->config(['general/locale/code' => 'pl_PL'])->getStoreLanguage());
        self::assertSame('de', $this->config(['general/locale/code' => ' DE_de '])->getStoreLanguage());
        self::assertSame('en', $this->config([])->getStoreLanguage());
    }

    public function testMaxSizeBytesHasADefaultAndAnUpperCap(): void
    {
        self::assertSame(5 * 1048576, $this->config([Config::PATH_MAX_SIZE_MB => '5'])->getMaxSizeBytes());
        self::assertSame(25 * 1048576, $this->config([Config::PATH_MAX_SIZE_MB => '0'])->getMaxSizeBytes());
        self::assertSame(25 * 1048576, $this->config([])->getMaxSizeBytes());
        self::assertSame(50 * 1048576, $this->config([Config::PATH_MAX_SIZE_MB => '50'])->getMaxSizeBytes());
        self::assertSame(50 * 1048576, $this->config([Config::PATH_MAX_SIZE_MB => '500'])->getMaxSizeBytes());
    }

    public function testDocumentTypesAreConfigurable(): void
    {
        $config = $this->config([
            Config::PATH_TYPES => "cert|Certificate\r\n sds | Sheet \nBad Code|X\nnolabel\nseventeen_letters|X",
        ]);

        self::assertSame(['cert' => 'Certificate', 'sds' => 'Sheet'], $config->getDocumentTypes());
        self::assertSame('Label', $config->getTypeLabel('label'));
        self::assertSame('gone', $config->getTypeLabel('gone'));
        self::assertSame(DocumentType::options(), $this->config([])->getDocumentTypes());
        self::assertSame(DocumentType::options(), $this->config([Config::PATH_TYPES => 'x'])->getDocumentTypes());
    }

    public function testLanguagesComeFromTheStoreViewsWhenNotConfigured(): void
    {
        $locales = [1 => 'pl_PL', 2 => 'en_GB', 3 => 'en_US'];

        self::assertSame(['en', 'pl'], $this->config([], $locales)->getLanguages());
        self::assertSame(['en', 'pl'], $this->config([], $locales)->getReportLanguages());
        $config = $this->config([Config::PATH_LANGUAGES => 'FR, de,xxx'], $locales);
        self::assertSame(['fr', 'de'], $config->getLanguages());
        self::assertSame(['en', 'pl'], $config->getReportLanguages());
    }

    public function testReportTypeAndLegacyLinks(): void
    {
        self::assertSame('sds', $this->config([])->getReportType());
        self::assertSame('cert', $this->config([Config::PATH_REPORT_REQUIRED_TYPE => 'cert'])->getReportType());
        self::assertFalse($this->config([])->areLegacyUrlsEnabled());
        self::assertTrue($this->config([Config::PATH_LEGACY_URLS => '1'])->areLegacyUrlsEnabled());
    }

    public function testReportSettings(): void
    {
        $config = $this->config([
            Config::PATH_REPORT_LANGUAGES => 'DE, en,pl,',
            Config::PATH_REPORT_MONTHS => '6',
        ]);

        self::assertSame(['de', 'en', 'pl'], $config->getReportLanguages());
        self::assertSame(6, $config->getReportMonths());
        self::assertSame(12, $this->config([Config::PATH_REPORT_MONTHS => '0'])->getReportMonths());
        self::assertSame(12, $this->config([])->getReportMonths());
    }

    public function testIgnoredSkusSplitOnNewlinesAndCommas(): void
    {
        $config = $this->config([
            Config::PATH_REPORT_IGNORED_SKUS => "A-1\r\nB-2, A-1\n\n C-3,",
        ]);

        self::assertSame(['A-1', 'B-2', 'C-3'], $config->getIgnoredSkus());
    }
}
