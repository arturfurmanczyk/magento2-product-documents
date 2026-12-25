<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model\Import;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;

/**
 * Reads the files uploaded with Mageplaza_ProductAttachments from the media directory.
 */
class SourceFiles
{
    public const MEDIA_DIR = 'mageplaza/product_attachments/attachment_file';

    public function __construct(private readonly Filesystem $filesystem)
    {
    }

    /**
     * @return string|null path relative to the media directory, null when the path is empty or unsafe
     */
    public function mediaPath(string $filePath): ?string
    {
        $relative = ltrim($filePath, '/\\');
        if ($relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) {
            return null;
        }

        return self::MEDIA_DIR . '/' . $relative;
    }

    /**
     * @return int|null null when the path is unsafe or there is no such file
     */
    public function size(string $filePath): ?int
    {
        $path = $this->mediaPath($filePath);
        if ($path === null) {
            return null;
        }
        $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);

        return $media->isFile($path) ? (int)($media->stat($path)['size'] ?? 0) : null;
    }

    public function read(string $filePath): string
    {
        $path = $this->mediaPath($filePath);
        if ($path === null) {
            throw new \InvalidArgumentException('Invalid source path.');
        }

        return (string)$this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->readFile($path);
    }
}
