<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model\Import;

use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\Import\Importer;
use Furman\ProductDocuments\Model\Import\LegacySource;
use Furman\ProductDocuments\Model\Import\SourceFiles;
use Furman\ProductDocuments\Model\PdfValidator;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Furman\ProductDocuments\Model\ResourceModel\DownloadCounter;
use Furman\ProductDocuments\Model\Storage;
use Furman\ProductDocuments\Test\Unit\FakeMedia;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Filesystem;
use PHPUnit\Framework\TestCase;

class ImporterTest extends TestCase
{
    private const PDF = "%PDF-1.4\ntest\n%%EOF\n";
    private const SOURCE = 'mageplaza/product_attachments/attachment_file';

    private FakeMedia $media;
    private object $source;
    private object $documents;
    private object $counter;
    private object $writer;

    protected function setUp(): void
    {
        $this->media = new FakeMedia();
        $this->media->files[self::SOURCE . '/s/d/x.pdf'] = self::PDF;

        $this->source = new class extends LegacySource {
            public array $files = [];
            public array $settings = [];
            public array $downloads = [];
            public array $saved = [];
            public bool $available = true;

            public function isAvailable(): bool
            {
                return $this->available;
            }

            public function getCustomerGroupIds(): array
            {
                return [0, 1, 2];
            }

            public function hasSavedSetting(string $path, string $scope, int $scopeId): bool
            {
                return in_array([$path, $scope, $scopeId], $this->saved, true);
            }

            public function __construct()
            {
            }

            public function getFiles(): array
            {
                return $this->files;
            }

            public function getProductIds(int $fileId): array
            {
                return [10, 99];
            }

            public function getDownloads(int $fileId): array
            {
                return $this->downloads;
            }

            public function getStoreIds(): array
            {
                return [0, 1, 2];
            }

            public function getSettings(): array
            {
                return $this->settings;
            }
        };
        $this->documents = new class extends Documents {
            public array $saved = [];

            public function __construct()
            {
            }

            public function getByLegacyId(int $legacyId): ?array
            {
                foreach ($this->saved as [$data]) {
                    if ($data['legacy_id'] === $legacyId) {
                        return $data;
                    }
                }

                return null;
            }

            public function getSkusByProductIds(array $ids): array
            {
                return [10 => 'A'];
            }

            public function transaction(callable $work): void
            {
                $before = $this->saved;
                try {
                    $work();
                } catch (\Throwable $e) {
                    $this->saved = $before;
                    throw $e;
                }
            }

            public function save(array $data, array $storeIds, ?array $productIds): int
            {
                $this->saved[] = [$data, $storeIds, $productIds];

                return count($this->saved);
            }
        };
        $this->counter = new class extends DownloadCounter {
            public array $added = [];
            public bool $fail = false;

            public function __construct()
            {
            }

            public function add(int $documentId, int $storeId, string $day, int $count): void
            {
                if ($this->fail) {
                    throw new \RuntimeException('counter');
                }
                $this->added[] = [$documentId, $storeId, $day, $count];
            }
        };
        $this->writer = new class implements WriterInterface {
            public array $saved = [];

            public function delete($path, $scope = 'default', $scopeId = 0)
            {
            }

            public function save($path, $value, $scope = 'default', $scopeId = 0)
            {
                $this->saved[] = [$path, $value, $scope, $scopeId];
            }
        };
    }

    public function testImportsOnceWithAssignmentsAndDownloads(): void
    {
        $this->source->files = [$this->row(['is_grid' => '1'])];
        $this->source->downloads = [
            ['store_id' => '1', 'day' => '2026-01-02', 'downloads' => '3'],
            ['store_id' => '1,2', 'day' => '2026-01-02', 'downloads' => '2'],
        ];

        $report = $this->importer()->run(false, 'de', 'sds');

        self::assertSame(1, $report['imported']);
        self::assertSame([], $report['errors']);
        self::assertCount(1, $report['warnings']);
        [$data, $storeIds, $productIds] = $this->documents->saved[0];
        self::assertSame('Sheet', $data['title']);
        self::assertSame('x.pdf', $data['file_name']);
        self::assertSame(5, $data['legacy_id']);
        self::assertSame(1, $data['is_active']);
        self::assertSame([0, 1], $storeIds);
        self::assertSame([10], $productIds);
        self::assertSame([[1, 1, '2026-01-02', 5]], $this->counter->added);
        self::assertSame(self::PDF, $this->media->files['furman/documents/' . $data['file_path']]);
        self::assertSame(self::PDF, $this->media->files[self::SOURCE . '/s/d/x.pdf'], 'The source stays');

        $second = $this->importer()->run(false, 'de', 'sds');

        self::assertSame(0, $second['imported']);
        self::assertSame(1, $second['skipped']);
        self::assertCount(1, $this->documents->saved);
        self::assertCount(1, $this->counter->added);
    }

    public function testTakesTheFileNameFromTheNameOrElseFromTheSourceFile(): void
    {
        $this->source->files = [
            $this->row(['file_id' => '1', 'name' => 'Safety data']),
            $this->row(['file_id' => '2', 'name' => ' ']),
        ];

        $this->importer()->run(false, 'de', 'sds');

        self::assertSame('Safety data.pdf', $this->documents->saved[0][0]['file_name']);
        self::assertSame('x.pdf', $this->documents->saved[1][0]['file_name']);
    }

    public function testReportsRowsThatCannotBeImported(): void
    {
        $this->media->files[self::SOURCE . '/s/d/bad.pdf'] = 'text';
        $this->source->files = [
            $this->row(['file_id' => '1', 'type' => '1']),
            $this->row(['file_id' => '2', 'file_path' => '/s/d/missing.pdf']),
            $this->row(['file_id' => '3', 'file_path' => '/s/../s/d/x.pdf']),
            $this->row(['file_id' => '4', 'file_path' => '/s/d/bad.pdf']),
        ];

        $report = $this->importer()->run(false, 'de', 'sds');

        self::assertSame(0, $report['imported']);
        self::assertCount(4, $report['errors']);
        self::assertSame([], $this->documents->saved);
    }

    public function testRejectsASourceFileThatIsTooLarge(): void
    {
        // The stubbed configuration allows 1 MB.
        $this->media->files[self::SOURCE . '/s/d/big.pdf'] = '%PDF-' . str_repeat('a', 1048576) . '%%EOF';
        $this->source->files = [$this->row(['file_path' => '/s/d/big.pdf'])];

        $report = $this->importer()->run(false, 'de', 'sds');

        self::assertSame(['File 5: The file is too large.'], $report['errors']);
        self::assertSame([], $this->documents->saved);
    }

    public function testCopiesSettings(): void
    {
        $this->source->settings = [
            ['scope' => 'stores', 'scope_id' => '2', 'path' => 'productattachments/general/title', 'value' => 'Files'],
        ];

        $this->importer()->run(false, 'de', 'sds');

        self::assertSame([['furman_documents/general/title', 'Files', 'stores', 2]], $this->writer->saved);
    }

    public function testKeepsASettingAlreadySavedForTheModule(): void
    {
        $this->source->settings = [
            ['scope' => 'default', 'scope_id' => '0', 'path' => 'productattachments/general/title', 'value' => 'Old'],
            ['scope' => 'stores', 'scope_id' => '2', 'path' => 'productattachments/general/title', 'value' => 'Files'],
        ];
        $this->source->saved = [['furman_documents/general/title', 'default', 0]];

        $report = $this->importer()->run(false, 'de', 'sds');

        self::assertSame([['furman_documents/general/title', 'Files', 'stores', 2]], $this->writer->saved);
        self::assertSame(
            'Kept furman_documents/general/title (default 0): a value is already saved.',
            $report['actions'][0]
        );
    }

    public function testWarnsAboutACustomerGroupRestrictionOnly(): void
    {
        $this->source->files = [
            $this->row(['file_id' => '1', 'customer_group' => '']),
            $this->row(['file_id' => '2', 'customer_group' => 'all']),
            $this->row(['file_id' => '3', 'customer_group' => '0,1,2']),
            $this->row(['file_id' => '4', 'customer_group' => '1']),
        ];

        $report = $this->importer()->run(true, 'de', 'sds');

        self::assertSame(
            ['File 4: The restriction "customer_group" is not carried over, the document is imported as inactive.'],
            $report['warnings']
        );
    }

    public function testImportsRestrictedFilesAndFilesWithoutStoreViewsAsInactive(): void
    {
        $this->source->files = [
            $this->row(['file_id' => '1', 'customer_login' => '1']),
            $this->row(['file_id' => '2', 'is_buyer' => '1']),
            $this->row(['file_id' => '3', 'customer_group' => '1']),
            $this->row(['file_id' => '4', 'store_ids' => '']),
            $this->row(['file_id' => '5', 'is_grid' => '1']),
        ];

        $report = $this->importer()->run(false, 'de', 'sds');

        self::assertSame(
            [0, 0, 0, 0, 1],
            array_map(static fn (array $saved): int => $saved[0]['is_active'], $this->documents->saved)
        );
        self::assertSame([], $this->documents->saved[3][1]);
        self::assertContains('File 4: No store view is set, the document is imported as inactive.', $report['warnings']);
        self::assertCount(5, $report['warnings']);
    }

    public function testWarnsAboutRuleConditions(): void
    {
        $empty = '{"type":"Combine","aggregator":"all","value":"1"}';
        $rule = '{"type":"Combine","conditions":[{"attribute":"sku","value":"A"}]}';
        $this->source->files = [
            $this->row(['file_id' => '1', 'conditions_serialized' => $empty]),
            $this->row(['file_id' => '2', 'conditions_serialized' => $rule]),
            $this->row(['file_id' => '3', 'conditions_serialized' => serialize(['conditions' => [['a' => 1]]])]),
            $this->row(['file_id' => '4', 'conditions_serialized' => 'broken']),
        ];

        $report = $this->importer()->run(true, 'de', 'sds');

        $message = 'Conditional product assignments are not carried over, assign the products by hand.';
        self::assertSame(['File 2: ' . $message, 'File 3: ' . $message, 'File 4: ' . $message], $report['warnings']);
    }

    public function testTurnsOnTheOldLinksOnlyAfterARealImport(): void
    {
        $setting = ['furman_documents/general/legacy_urls', '1', 'default', 0];
        $this->source->files = [$this->row()];

        $this->importer()->run(true, 'de', 'sds');
        self::assertSame([], $this->writer->saved);

        $this->importer()->run(false, 'de', 'sds');
        self::assertSame([$setting], $this->writer->saved);
    }

    public function testReportsAShopWithoutMageplaza(): void
    {
        $this->source->available = false;

        $report = $this->importer()->run(false, 'de', 'sds');

        self::assertSame(['The Mageplaza tables were not found, nothing to import.'], $report['errors']);
        self::assertSame([], $this->writer->saved);
    }

    public function testSavesNothingWhenDownloadCountsFailSoThatTheNextRunCompletes(): void
    {
        $this->source->files = [$this->row()];
        $this->source->downloads = [['store_id' => '1', 'day' => '2026-01-02', 'downloads' => '3']];
        $this->counter->fail = true;

        $report = $this->importer()->run(false, 'de', 'sds');

        self::assertSame(0, $report['imported']);
        self::assertSame(['File 5: The document was not saved, run the import again: counter'], $report['errors']);
        self::assertSame([], $this->documents->saved);

        $this->counter->fail = false;
        $report = $this->importer()->run(false, 'de', 'sds');

        self::assertSame(1, $report['imported']);
        self::assertSame([[1, 1, '2026-01-02', 3]], $this->counter->added);
    }

    public function testDryRunWritesNothing(): void
    {
        $this->source->files = [$this->row()];
        $this->source->downloads = [['store_id' => '1', 'day' => '2026-01-02', 'downloads' => '3']];
        $this->source->settings = [
            ['scope' => 'default', 'scope_id' => '0', 'path' => 'productattachments/general/enabled', 'value' => '1'],
        ];

        $report = $this->importer()->run(true, 'de', 'sds');

        self::assertSame(1, $report['imported']);
        self::assertCount(3, $report['actions']);
        self::assertSame([], $this->documents->saved);
        self::assertSame([], $this->counter->added);
        self::assertSame([], $this->writer->saved);
        self::assertSame([self::SOURCE . '/s/d/x.pdf'], array_keys($this->media->files));
    }

    private function row(array $values = []): array
    {
        return $values + [
            'file_id' => '5',
            'label' => 'Sheet',
            'name' => 'x',
            'status' => '1',
            'store_ids' => '0,1',
            'file_path' => '/s/d/x.pdf',
            'type' => '0',
            'priority' => '3',
        ];
    }

    private function storeManager(): \Magento\Store\Model\StoreManagerInterface
    {
        $storeManager = $this->createStub(\Magento\Store\Model\StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn([]);

        return $storeManager;
    }

    private function importer(): Importer
    {
        $scopeConfig = new class implements ScopeConfigInterface {
            public function getValue($path, $scopeType = null, $scopeCode = null)
            {
                return str_ends_with($path, '/languages') || str_ends_with($path, '/types') ? '' : '1';
            }

            public function isSetFlag($path, $scopeType = null, $scopeCode = null)
            {
                return true;
            }
        };
        $events = new class implements ManagerInterface {
            public function dispatch($eventName, array $data = [])
            {
            }
        };

        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($this->media);
        $filesystem->method('getDirectoryWrite')->willReturn($this->media);

        return new Importer(
            $this->source,
            new SourceFiles($filesystem),
            $this->documents,
            new Storage($filesystem),
            new PdfValidator(),
            new Config($scopeConfig, $this->storeManager()),
            $this->counter,
            $this->writer,
            $events
        );
    }
}
