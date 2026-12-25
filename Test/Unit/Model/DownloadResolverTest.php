<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model;

use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\DownloadResolver;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Furman\ProductDocuments\Model\Storage;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

class DownloadResolverTest extends TestCase
{
    private const PATH = 'ab/abababababababababababababababab.pdf';

    public function testDocumentIdOnNewRouteAndLegacyIdOnOldRoute(): void
    {
        $resolver = $this->resolver();

        self::assertSame(1, $resolver->resolve('productdocuments', '1', 2)['document_id']);
        self::assertSame(2, $resolver->resolve('mpattachments', '1', 2)['document_id']);
    }

    public function testOldLinksAreAnsweredOnlyWhenTurnedOn(): void
    {
        $resolver = $this->resolver([], true, true, false);

        self::assertNull($resolver->resolve('mpattachments', '1', 2));
        self::assertNotNull($resolver->resolve('productdocuments', '1', 2));
    }

    public function testRejectsIdsThatAreNotDigits(): void
    {
        $resolver = $this->resolver();

        foreach ([null, '', '1a', '-1', ' 1', "1\n", ['1'], 1.0] as $id) {
            self::assertNull($resolver->resolve('productdocuments', $id, 2));
        }
    }

    public function testRejectsUnavailableDocuments(): void
    {
        self::assertNull($this->resolver()->resolve('productdocuments', '9', 2));
        self::assertNull($this->resolver(['is_active' => 0])->resolve('productdocuments', '1', 2));
        self::assertNull($this->resolver(['store_ids' => [3]])->resolve('productdocuments', '1', 2));
        self::assertNull($this->resolver([], false)->resolve('productdocuments', '1', 2));
        self::assertNull($this->resolver([], true, false)->resolve('productdocuments', '1', 2));
    }

    public function testAcceptsDocumentAssignedToCurrentStore(): void
    {
        self::assertNotNull($this->resolver(['store_ids' => [2]])->resolve('productdocuments', '1', 2));
    }

    private function resolver(
        array $changes = [],
        bool $enabled = true,
        bool $fileExists = true,
        bool $legacy = true
    ): DownloadResolver
    {
        $row = $changes + ['document_id' => 1, 'is_active' => 1, 'store_ids' => [0], 'file_path' => self::PATH];

        $documents = new class ($row) extends Documents {
            public function __construct(private readonly array $row)
            {
            }

            public function get(int $id): ?array
            {
                return $id === 1 ? $this->row : null;
            }

            public function getByLegacyId(int $legacyId): ?array
            {
                return $legacyId === 1 ? ['document_id' => 2] + $this->row : null;
            }
        };

        $scopeConfig = new class ($enabled, $legacy) implements ScopeConfigInterface {
            public function __construct(private readonly bool $enabled, private readonly bool $legacy)
            {
            }

            public function getValue($path, $scopeType = null, $scopeCode = null)
            {
                if ($path === Config::PATH_LEGACY_URLS) {
                    return $this->legacy ? '1' : '0';
                }

                return $this->enabled ? '1' : '0';
            }

            public function isSetFlag($path, $scopeType = null, $scopeCode = null)
            {
                return $this->enabled;
            }
        };

        $storage = new class ($fileExists) extends Storage {
            public function __construct(private readonly bool $fileExists)
            {
            }

            public function exists(string $relative): bool
            {
                return $this->fileExists;
            }
        };

        return new DownloadResolver($documents, new Config($scopeConfig, $this->createStub(\Magento\Store\Model\StoreManagerInterface::class)), $storage);
    }
}
