<?php
declare(strict_types=1);

namespace {
    // Minimal stubs, only used when the real Magento classes are not available.
    if (!interface_exists('Magento\Framework\App\Action\HttpGetActionInterface')) {
        eval('namespace Magento\Framework\App\Action; interface HttpGetActionInterface {
            public function execute();
        }');
    }
    if (!class_exists('Magento\Framework\App\Filesystem\DirectoryList')) {
        eval('namespace Magento\Framework\App\Filesystem; class DirectoryList { const MEDIA = "media"; }');
    }
    if (!class_exists('Magento\Framework\App\Request\Http')) {
        eval('namespace Magento\Framework\App\Request; class Http {
            public function getRouteName() {}
            public function getParam($key, $defaultValue = null) {}
            public function isGet() {}
        }');
    }
    if (!class_exists('Magento\Framework\Controller\Result\RawFactory')) {
        eval('namespace Magento\Framework\Controller\Result; class RawFactory {
            public function create() {}
        }');
    }
    if (!class_exists('Magento\Framework\Controller\Result\ForwardFactory')) {
        eval('namespace Magento\Framework\Controller\Result; class ForwardFactory {
            public function create() {}
        }');
    }
    if (!interface_exists('Psr\Log\LoggerInterface')) {
        eval('namespace Psr\Log; interface LoggerInterface {
            public function error($message, array $context = []);
        }');
    }
    if (!interface_exists('Magento\Store\Model\StoreManagerInterface')) {
        eval('namespace Magento\Store\Model; interface StoreManagerInterface {
            public function getStore($storeId = null);
        }');
    }
}

namespace Furman\ProductDocuments\Test\Unit\Controller {

    use Furman\ProductDocuments\Controller\File\Download;
    use Furman\ProductDocuments\Controller\File\Viewonline;
    use Furman\ProductDocuments\Model\DownloadResolver;
    use Furman\ProductDocuments\Model\ResourceModel\DownloadCounter;
    use Magento\Framework\App\Request\Http as Request;
    use Magento\Framework\Controller\Result\ForwardFactory;
    use Magento\Framework\Controller\Result\RawFactory;
    use Magento\Framework\Filesystem;
    use Magento\Store\Model\StoreManagerInterface;
    use PHPUnit\Framework\TestCase;
    use Psr\Log\LoggerInterface;

    class DownloadTest extends TestCase
    {
        private const CONTENT = "%PDF-1.4\ntest";

        private int $counted = 0;

        public function testSendsTheFileAsAnAttachmentWithPrivateHeaders(): void
        {
            $result = $this->controller(Download::class)->execute();

            self::assertSame(self::CONTENT, $result->contents);
            self::assertSame(
                [
                    'Content-Type' => 'application/pdf',
                    'Content-Length' => (string)strlen(self::CONTENT),
                    'Content-Disposition' => 'attachment; filename="a.pdf"',
                    'Cache-Control' => 'private, no-store, max-age=0',
                    'X-Content-Type-Options' => 'nosniff',
                    'X-Robots-Tag' => 'noindex',
                ],
                $result->headers
            );
            self::assertSame(1, $this->counted);
        }

        public function testViewOnlineIsShownInline(): void
        {
            $result = $this->controller(Viewonline::class)->execute();

            self::assertSame('inline; filename="a.pdf"', $result->headers['Content-Disposition']);
        }

        public function testFileNameCannotBreakTheHeader(): void
        {
            $result = $this->controller(Download::class, "a\"\r\nX: \u{0142}.pdf")->execute();

            self::assertSame(
                "attachment; filename=\"a_X: _.pdf\"; filename*=UTF-8''a_X%3A%20%C5%82.pdf",
                $result->headers['Content-Disposition']
            );
        }

        public function testMissingFileIsNotFoundAndNotCounted(): void
        {
            self::assertSame('noroute', $this->controller(Download::class, 'a.pdf', false)->execute());
            self::assertSame(0, $this->counted);
        }

        public function testUnreadableFileIsNotSentAsAnEmptyDocument(): void
        {
            // Remote storage returns an empty string when reading fails.
            $result = $this->controller(Download::class, 'a.pdf', true, true, '')->execute();

            self::assertSame('noroute', $result);
            self::assertSame(0, $this->counted);
        }

        public function testHeadRequestIsNotCounted(): void
        {
            $this->controller(Download::class, 'a.pdf', true, false)->execute();

            self::assertSame(0, $this->counted);
        }

        private function controller(
            string $class,
            string $fileName = 'a.pdf',
            bool $fileExists = true,
            bool $isGet = true,
            string $content = self::CONTENT
        ): Download {
            $request = $this->createStub(Request::class);
            $request->method('isGet')->willReturn($isGet);
            $resolver = $this->createStub(DownloadResolver::class);
            $resolver->method('resolve')->willReturn(
                ['document_id' => 1, 'file_name' => $fileName, 'file_path' => 'ab/a.pdf']
            );
            $counter = $this->createStub(DownloadCounter::class);
            $counter->method('record')->willReturnCallback(function (): void {
                $this->counted++;
            });
            $store = new class {
                public function getId(): int
                {
                    return 2;
                }
            };
            $storeManager = $this->createStub(StoreManagerInterface::class);
            $storeManager->method('getStore')->willReturn($store);
            $rawFactory = $this->createStub(RawFactory::class);
            $rawFactory->method('create')->willReturn(new class {
                public array $headers = [];
                public string $contents = '';

                public function setHeader(string $name, string $value, bool $replace = false): void
                {
                    $this->headers[$name] = $value;
                }

                public function setContents(string $contents): void
                {
                    $this->contents = $contents;
                }
            });
            $forwardFactory = $this->createStub(ForwardFactory::class);
            $forwardFactory->method('create')->willReturn(new class {
                public function forward(string $action): string
                {
                    return $action;
                }
            });
            $media = new class ($fileExists, $content) {
                public function __construct(private readonly bool $exists, private readonly string $content)
                {
                }

                public function isFile(string $path): bool
                {
                    return $this->exists && $path === 'furman/documents/ab/a.pdf';
                }

                public function readFile(string $path): string
                {
                    return $this->content;
                }
            };
            $filesystem = $this->createStub(Filesystem::class);
            $filesystem->method('getDirectoryRead')->willReturn($media);

            return new $class(
                $request,
                $resolver,
                $counter,
                $storeManager,
                $rawFactory,
                $filesystem,
                $forwardFactory,
                $this->createStub(LoggerInterface::class)
            );
        }
    }
}
