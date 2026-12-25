<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Controller\File;

use Furman\ProductDocuments\Model\DownloadResolver;
use Furman\ProductDocuments\Model\ResourceModel\DownloadCounter;
use Furman\ProductDocuments\Model\Storage;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Filesystem;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Download implements HttpGetActionInterface
{
    protected const DISPOSITION = 'attachment';

    public function __construct(
        private readonly Request $request,
        private readonly DownloadResolver $resolver,
        private readonly DownloadCounter $counter,
        private readonly StoreManagerInterface $storeManager,
        private readonly RawFactory $rawFactory,
        private readonly Filesystem $filesystem,
        private readonly ForwardFactory $forwardFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute()
    {
        $storeId = (int)$this->storeManager->getStore()->getId();
        $document = $this->resolver->resolve(
            (string)$this->request->getRouteName(),
            $this->request->getParam('id'),
            $storeId
        );
        if ($document === null) {
            return $this->notFound();
        }

        $content = $this->readFile((string)$document['file_path']);
        if ($content === null) {
            return $this->notFound();
        }

        // Not FileFactory: its response replaces Cache-Control and Pragma when it is sent.
        $result = $this->rawFactory->create();
        $result->setHeader('Content-Type', 'application/pdf', true);
        $result->setHeader('Content-Length', (string)strlen($content), true);
        $result->setHeader('Content-Disposition', $this->getDisposition((string)$document['file_name']), true);
        $result->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
        $result->setHeader('X-Content-Type-Options', 'nosniff', true);
        $result->setHeader('X-Robots-Tag', 'noindex', true);
        $result->setContents($content);

        if ($this->request->isGet()) {
            try {
                $this->counter->record((int)$document['document_id'], $storeId);
            } catch (\Throwable $e) {
                $this->logger->error('Document download was not counted.', ['exception' => $e]);
            }
        }

        return $result;
    }

    private function notFound()
    {
        return $this->forwardFactory->create()->forward('noroute');
    }

    private function readFile(string $filePath): ?string
    {
        $path = Storage::MEDIA_DIR . '/' . $filePath;
        try {
            $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);

            $content = $media->isFile($path) ? (string)$media->readFile($path) : '';

            // A stored document is never empty; a remote driver returns '' when reading fails.
            return $content === '' ? null : $content;
        } catch (\Throwable $e) {
            $this->logger->error('Document file cannot be read.', ['exception' => $e]);

            return null;
        }
    }

    private function getDisposition(string $fileName): string
    {
        // Nothing that could end the quoted value or the header line.
        $name = trim((string)preg_replace('~[\x00-\x1F\x7F"\\\\/]+~', '_', $fileName));
        $name = $name === '' ? 'document.pdf' : $name;
        $ascii = (string)preg_replace('/[^\x20-\x7E]+/', '_', $name);
        $value = static::DISPOSITION . '; filename="' . $ascii . '"';

        return $ascii === $name ? $value : $value . "; filename*=UTF-8''" . rawurlencode($name);
    }
}
