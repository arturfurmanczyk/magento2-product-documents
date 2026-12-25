<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model;

use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\PdfValidator;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Furman\ProductDocuments\Model\SaveDocument;
use Furman\ProductDocuments\Model\Storage;
use Furman\ProductDocuments\Test\Unit\FakeMedia;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use PHPUnit\Framework\TestCase;

class SaveDocumentTest extends TestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj\n%%EOF\n";
    private const POST = [
        'title' => ' Card ',
        'type' => 'sds',
        'language' => 'pl',
        'version' => '2.0',
        'issue_date' => '2026-02-28',
        'is_active' => '1',
        'store_ids' => ['1', '2'],
        'sort_order' => '5',
        'skus' => '',
    ];

    private string $dir;
    private object $documents;
    private object $events;
    private FakeMedia $media;
    private array $settings = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/furman_' . bin2hex(random_bytes(8));
        mkdir($this->dir);
        $this->media = new FakeMedia();

        $this->documents = new class extends Documents {
            public array $saved = [];

            public function __construct()
            {
            }

            public function get(int $id): ?array
            {
                return $id === 3
                    ? ['document_id' => '3', 'file_name' => 'old.pdf', 'store_ids' => [0], 'product_ids' => [10, 11]]
                    : null;
            }

            public function getProductIdsBySkus(array $skus): array
            {
                $known = ['ABC' => 11, '123' => 12];

                return array_filter(
                    $known,
                    static fn ($sku): bool => in_array(strtolower((string)$sku), array_map('strtolower', $skus), true),
                    ARRAY_FILTER_USE_KEY
                );
            }

            public function save(array $data, array $storeIds, ?array $productIds): int
            {
                $this->saved[] = [$data, $storeIds, $productIds];

                return $data['document_id'] ?? 7;
            }
        };

        $this->events = new class implements ManagerInterface {
            public array $tags = [];

            public function dispatch($eventName, array $data = [])
            {
                $this->tags[$eventName] = $data['object']->getIdentities();
            }
        };
    }

    protected function tearDown(): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->dir);
    }

    public function testCreatesDocument(): void
    {
        $result = $this->service()->execute(self::POST, $this->upload());

        self::assertSame(['id' => 7, 'warnings' => []], $result);
        [$data, $storeIds, $productIds] = $this->documents->saved[0];
        self::assertSame('Card', $data['title']);
        self::assertSame('sds', $data['type']);
        self::assertSame('pl', $data['language']);
        self::assertSame('2.0', $data['version']);
        self::assertSame('2026-02-28', $data['issue_date']);
        self::assertSame(1, $data['is_active']);
        self::assertSame(5, $data['sort_order']);
        self::assertSame('my card.pdf', $data['file_name']);
        self::assertSame(strlen(self::PDF), $data['file_size']);
        self::assertSame(hash('sha256', self::PDF), $data['sha256']);
        self::assertSame(self::PDF, $this->media->files['furman/documents/' . $data['file_path']]);
        self::assertArrayNotHasKey('document_id', $data);
        self::assertSame([1, 2], $storeIds);
        self::assertSame([], $productIds);
    }

    public function testEmptyFieldsUseDefaults(): void
    {
        $post = ['title' => '', 'type' => 'other', 'language' => 'en', 'version' => '', 'issue_date' => '',
            'sort_order' => '', 'store_ids' => ['0', '2', 'x']];
        $this->service()->execute($post, $this->upload());

        [$data, $storeIds, $productIds] = $this->documents->saved[0];
        self::assertSame('my card', $data['title']);
        self::assertNull($data['version']);
        self::assertNull($data['issue_date']);
        self::assertSame(0, $data['is_active']);
        self::assertSame(0, $data['sort_order']);
        self::assertSame([0], $storeIds);
        self::assertNull($productIds, 'Without the SKU field the assignments stay as they are');
    }

    public function testEditWithoutFileKeepsFileColumnsAndCleansOldAndNewProducts(): void
    {
        $result = $this->service()->execute(
            ['document_id' => '3', 'skus' => "abc\n123, nope"] + self::POST,
            ['name' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0]
        );

        self::assertSame(['id' => 3, 'warnings' => ['Unknown SKUs: nope']], $result);
        [$data, , $productIds] = $this->documents->saved[0];
        self::assertSame(3, $data['document_id']);
        foreach (['file_path', 'file_name', 'file_size', 'sha256'] as $column) {
            self::assertArrayNotHasKey($column, $data);
        }
        self::assertSame([11, 12], $productIds);

        $tags = $this->events->tags['clean_cache_by_tags'];
        foreach ([10, 11, 12] as $id) {
            self::assertContains('catalog_product_' . $id, $tags);
        }
    }

    public function testEditWithFileReplacesFile(): void
    {
        $this->service()->execute(['document_id' => '3'] + self::POST, $this->upload());

        [$data] = $this->documents->saved[0];
        self::assertSame('my card.pdf', $data['file_name']);
        self::assertSame(self::PDF, $this->media->files['furman/documents/' . $data['file_path']]);
    }

    public function testRejectsInvalidFields(): void
    {
        $cases = [
            'Please choose a valid document type.' => ['type' => 'exe'],
            'The language must be a two-letter lower-case code.' => ['language' => 'PL'],
            'The version is too long.' => ['version' => str_repeat('1', 33)],
            'The issue date must have the format yyyy-MM-dd.' => ['issue_date' => '2026-02-30'],
            'The sort order must be a whole number.' => ['sort_order' => '1.5'],
            'The title is too long.' => ['title' => str_repeat('a', 256)],
            'This document no longer exists.' => ['document_id' => '99'],
        ];

        foreach ($cases as $message => $changes) {
            $this->assertRejected($message, $changes + self::POST, $this->upload());
        }
    }

    public function testRejectsAnEmptyStoreSelection(): void
    {
        $message = 'Please select at least one store view.';
        $post = self::POST;
        unset($post['store_ids']);

        $this->assertRejected($message, $post, $this->upload());
        $this->assertRejected($message, ['store_ids' => []] + self::POST, $this->upload());
        $this->assertRejected($message, ['store_ids' => ['x', '']] + self::POST, $this->upload());
    }

    public function testUsesTheConfiguredTypesAndLanguages(): void
    {
        $this->settings = [Config::PATH_TYPES => 'cert|Certificate', Config::PATH_LANGUAGES => 'fr'];

        $this->assertRejected('Please choose a valid document type.', self::POST, $this->upload());
        $this->assertRejected(
            'Please choose one of the configured languages.',
            ['type' => 'cert'] + self::POST,
            $this->upload()
        );

        $this->service()->execute(['type' => 'cert', 'language' => 'fr'] + self::POST, $this->upload());
        self::assertSame('cert', $this->documents->saved[0][0]['type']);
    }

    public function testRejectsInvalidUploads(): void
    {
        $this->assertRejected('Please choose a PDF file.', self::POST, null);
        $this->assertRejected('The file is too large.', self::POST, ['error' => UPLOAD_ERR_INI_SIZE] + $this->upload());
        $this->assertRejected('The file upload failed.', self::POST, ['error' => UPLOAD_ERR_PARTIAL] + $this->upload());
        $this->assertRejected('The file upload failed.', self::POST, ['tmp_name' => ['x']] + $this->upload());
        $this->assertRejected('The file is not a PDF document.', self::POST, $this->upload('text'));
    }

    public function testFileMustComeFromAnHttpUpload(): void
    {
        $this->assertRejected('The file upload failed.', self::POST, $this->upload(), $this->service(false));
    }

    private function assertRejected(string $message, array $post, ?array $file, ?SaveDocument $service = null): void
    {
        $actual = null;
        try {
            ($service ?? $this->service())->execute($post, $file);
        } catch (LocalizedException $e) {
            $actual = $e->getMessage();
        }

        self::assertSame($message, $actual);
        self::assertSame([], $this->documents->saved);
        self::assertSame([], $this->events->tags);
        self::assertSame([], $this->media->files);
    }

    private function upload(string $content = self::PDF): array
    {
        $path = $this->dir . '/upload';
        file_put_contents($path, $content);

        return ['name' => 'my card.pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)];
    }

    private function filesystem(): Filesystem
    {
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($this->media);
        $filesystem->method('getDirectoryWrite')->willReturn($this->media);

        return $filesystem;
    }

    private function storeManager(): \Magento\Store\Model\StoreManagerInterface
    {
        $storeManager = $this->createStub(\Magento\Store\Model\StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn([]);

        return $storeManager;
    }

    /**
     * @param bool $trustUploads false keeps the real is_uploaded_file()
     */
    private function service(bool $trustUploads = true): SaveDocument
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn (string $path): mixed => $this->settings[$path] ?? null
        );

        return new SaveDocument(
            $this->documents,
            new Storage($this->filesystem()),
            new PdfValidator(),
            new Config($scopeConfig, $this->storeManager()),
            $this->events,
            $trustUploads ? static fn (string $path): bool => is_file($path) : null
        );
    }
}
