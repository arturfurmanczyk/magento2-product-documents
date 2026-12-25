<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Observer;

use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Furman\ProductDocuments\Observer\SaveProductDocuments;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Registry;
use PHPUnit\Framework\TestCase;

class SaveProductDocumentsTest extends TestCase
{
    private const DATA = ['furman_documents_present' => '1', 'furman_documents' => ['4', 'x', '5']];

    public function testSavesDocumentsOfTheEditedProductOnly(): void
    {
        $edited = $this->product(20);
        $variation = $this->product(21);

        self::assertSame([[20, [4, 5]]], $this->save(['id' => '20', 'product' => self::DATA], $edited, [$variation, $edited]));
    }

    public function testSavesDocumentsOfANewProductButNotOfItsVariations(): void
    {
        $new = $this->product(30);
        $variation = $this->product(29);

        self::assertSame([[30, [4, 5]]], $this->save(['product' => self::DATA], $new, [$variation, $new]));
    }

    public function testMissingListRemovesAllDocuments(): void
    {
        $product = $this->product(20);
        $params = ['id' => '20', 'product' => ['furman_documents_present' => '1']];

        self::assertSame([[20, []]], $this->save($params, $product, [$product]));
    }

    public function testDoesNothingWithoutMarkerOrPermission(): void
    {
        $product = $this->product(20);

        self::assertSame([], $this->save(['id' => '20', 'product' => ['name' => 'x']], $product, [$product]));
        self::assertSame([], $this->save(['id' => '20', 'product' => self::DATA], $product, [$product], false));
    }

    /**
     * @param object[] $savedProducts products saved in one request, in this order
     * @return array calls of setForProduct
     */
    private function save(array $params, object $current, array $savedProducts, bool $allowed = true): array
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn (string $key): mixed => $params[$key] ?? null);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);
        $registry = new Registry();
        $registry->register('current_product', $current);

        $documents = new class extends Documents {
            public array $calls = [];

            public function __construct()
            {
            }

            public function setForProduct(int $productId, array $documentIds): void
            {
                $this->calls[] = [$productId, $documentIds];
            }
        };

        $observer = new SaveProductDocuments(
            $request,
            $authorization,
            $documents,
            $this->createStub(ManagerInterface::class),
            $registry
        );
        foreach ($savedProducts as $product) {
            $event = new class ($product) {
                public function __construct(private readonly object $product)
                {
                }

                public function getProduct(): object
                {
                    return $this->product;
                }
            };
            $observer->execute(new Observer(['event' => $event]));
        }

        return $documents->calls;
    }

    private function product(int $id): object
    {
        return new class ($id) {
            public function __construct(private readonly int $id)
            {
            }

            public function getId(): string
            {
                return (string)$this->id;
            }
        };
    }
}
