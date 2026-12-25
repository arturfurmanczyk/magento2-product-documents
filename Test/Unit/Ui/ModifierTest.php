<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Ui;

use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\Config\Source\DocumentType;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Furman\ProductDocuments\Ui\DataProvider\Product\Form\Modifier\Documents as Modifier;
use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ModifierTest extends TestCase
{
    public function testOptionsShowTheTypeLabel(): void
    {
        $documents = new class extends Documents {
            public function __construct()
            {
            }

            public function listAll(): array
            {
                return [['document_id' => '4', 'title' => 'Card', 'type' => 'cert', 'language' => 'pl']];
            }
        };
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $modifier = new Modifier(
            $documents,
            $this->createStub(LocatorInterface::class),
            $authorization,
            $this->config()
        );

        $meta = $modifier->modifyMeta([]);

        self::assertSame(
            [['value' => '4', 'label' => 'Card (Certificate, pl)']],
            $meta['furman_documents']['children']['furman_documents']['arguments']['data']['config']['options']
        );
        self::assertSame(
            [['value' => 'cert', 'label' => 'Certificate']],
            (new DocumentType($this->config()))->toOptionArray()
        );
    }

    private function config(): Config
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('cert|Certificate');

        return new Config($scopeConfig, $this->createStub(StoreManagerInterface::class));
    }
}
