<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit;

/**
 * The media directory held in memory, as a remote storage would be: nothing exists on the local disk.
 */
class FakeMedia
{
    /** @var array<string, string> relative path => content */
    public array $files = [];
    /** @var string[] */
    public array $directories = [];
    /** Number of bytes that arrive on a write; null means all, -1 means nothing is stored. */
    public ?int $arrives = null;

    public function create(string $path): bool
    {
        $this->directories[] = $path;

        return true;
    }

    public function writeFile(string $path, string $content): int
    {
        if ($this->arrives !== -1) {
            $this->files[$path] = $this->arrives === null ? $content : substr($content, 0, $this->arrives);
        }

        return strlen($content);
    }

    public function isFile(string $path): bool
    {
        return isset($this->files[$path]);
    }

    public function stat(string $path): array
    {
        return ['size' => strlen($this->files[$path])];
    }

    public function readFile(string $path): string
    {
        return $this->files[$path];
    }
}
