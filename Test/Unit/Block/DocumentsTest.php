<?php
declare(strict_types=1);

namespace {
    // Minimal stubs, only used when the real Magento classes are not available.
    if (!interface_exists('Magento\Framework\DataObject\IdentityInterface')) {
        eval('namespace Magento\Framework\DataObject; interface IdentityInterface {
            public function getIdentities();
        }');
    }
    if (!interface_exists('Magento\Framework\Locale\ResolverInterface')) {
        eval('namespace Magento\Framework\Locale; interface ResolverInterface {
            public function getLocale();
        }');
    }
}

namespace Furman\ProductDocuments\Test\Unit\Block {

    use Furman\ProductDocuments\Block\Product\Documents;
    use Furman\ProductDocuments\Model\Config;
    use Furman\ProductDocuments\Model\DocumentType;
    use Furman\ProductDocuments\Model\ResourceModel\Documents as DocumentResource;
    use Magento\Catalog\Model\Product;
    use Magento\Framework\App\Config\ScopeConfigInterface;
    use Magento\Framework\Registry;
    use Magento\Store\Model\StoreManagerInterface;
    use Magento\Framework\Locale\ResolverInterface;
    use PHPUnit\Framework\TestCase;

    class DocumentsTest extends TestCase
    {
        public function testKnownLanguageIsShownByName(): void
        {
            self::assertSame('German', $this->block()->getLanguageName('de'));
        }

        public function testUnknownLanguageFallsBackToUpperCasedCode(): void
        {
            self::assertSame('QQ', $this->block()->getLanguageName('qq'));
        }

        public function testFileSizeUsesTheDecimalMarkOfTheStoreLocale(): void
        {
            self::assertSame('1.5 MB', $this->block()->getFileSizeLabel(1572864));
            self::assertSame('1,5 MB', $this->block('de_DE')->getFileSizeLabel(1572864));
            self::assertSame('2,0 MB', $this->block('pl_PL')->getFileSizeLabel(2097152));
            self::assertSame('2 KB', $this->block('de_DE')->getFileSizeLabel(2048));
        }

        public function testTypeLabelsAreTheSameAsInTheAdmin(): void
        {
            foreach (DocumentType::options() as $code => $label) {
                self::assertSame($label, $this->block()->getTypeLabel($code));
            }
            self::assertSame('unknown', $this->block()->getTypeLabel('unknown'));
        }

        public function testCacheIdentitiesCoverTheChildrenOfAConfigurableProduct(): void
        {
            self::assertSame(['cat_p_20', 'cat_p_21', 'cat_p_22'], $this->productBlock('configurable')->getIdentities());
            self::assertSame(['cat_p_20'], $this->productBlock('simple')->getIdentities());
        }

        private function productBlock(string $typeId): Documents
        {
            $registry = new Registry();
            $product = $this->createStub(Product::class);
            $product->method('getId')->willReturn(20);
            $product->method('getTypeId')->willReturn($typeId);
            $registry->register('product', $product);
            $resource = new class extends DocumentResource {
                public function __construct()
                {
                }

                public function getChildIds(int $productId): array
                {
                    return [21, 22];
                }
            };

            $block = $this->block();
            foreach (['registry' => $registry, 'repository' => $resource] as $name => $value) {
                (new \ReflectionProperty(Documents::class, $name))->setValue($block, $value);
            }

            return $block;
        }

        private function block(string $locale = 'en_US'): Documents
        {
            $localeResolver = $this->createStub(ResolverInterface::class);
            $localeResolver->method('getLocale')->willReturn($locale);

            $block = (new \ReflectionClass(Documents::class))->newInstanceWithoutConstructor();
            $property = new \ReflectionProperty(Documents::class, 'localeResolver');
            $property->setAccessible(true);
            $property->setValue($block, $localeResolver);
            $config = new Config(
                $this->createStub(ScopeConfigInterface::class),
                $this->createStub(StoreManagerInterface::class)
            );
            (new \ReflectionProperty(Documents::class, 'config'))->setValue($block, $config);

            return $block;
        }
    }
}
