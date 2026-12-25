<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;

/**
 * Stores document files under random names. Files are never deleted by the module.
 *
 * All access goes through the media directory with relative paths, so that it works with a local
 * or shared disk and with Magento Remote Storage.
 */
class Storage
{
    public const MEDIA_DIR = 'furman/documents';

    public function __construct(private readonly Filesystem $filesystem)
    {
    }

    /**
     * Copies a file of the local disk (such as an upload) into the media directory.
     *
     * @return array{path:string,size:int,sha256:string}
     */
    public function store(string $sourcePath): array
    {
        if (!is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new \RuntimeException('The source file cannot be read.');
        }
        $content = file_get_contents($sourcePath);
        if ($content === false) {
            throw new \RuntimeException('The source file cannot be read.');
        }

        return $this->storeContent($content);
    }

    /**
     * @return array{path:string,size:int,sha256:string}
     */
    public function storeContent(string $content): array
    {
        $name = bin2hex(random_bytes(16));
        $relative = substr($name, 0, 2) . '/' . $name . '.pdf';
        $target = $this->mediaPath($relative);

        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $media->create(dirname($target));
        $media->writeFile($target, $content);

        // A remote driver may only log a failed write, so check what has arrived.
        if (!$media->isFile($target) || (int)($media->stat($target)['size'] ?? -1) !== strlen($content)) {
            throw new \RuntimeException('The file cannot be stored.');
        }

        return [
            'path' => $relative,
            'size' => strlen($content),
            'sha256' => hash('sha256', $content),
        ];
    }

    /**
     * @return string path relative to the media directory
     */
    public function mediaPath(string $relative): string
    {
        if (preg_match('~^[0-9a-f]{2}/[0-9a-f]{32}\.pdf\z~', $relative) !== 1) {
            throw new \InvalidArgumentException('Invalid document path.');
        }

        return self::MEDIA_DIR . '/' . $relative;
    }

    public function exists(string $relative): bool
    {
        try {
            $path = $this->mediaPath($relative);
        } catch (\InvalidArgumentException $e) {
            return false;
        }

        return $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->isFile($path);
    }
}
