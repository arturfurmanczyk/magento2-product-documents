<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Model;

use Furman\ProductDocuments\Model\Storage;
use Furman\ProductDocuments\Test\Unit\FakeMedia;
use Magento\Framework\Filesystem;
use PHPUnit\Framework\TestCase;

class StorageTest extends TestCase
{
    private FakeMedia $media;

    protected function setUp(): void
    {
        $this->media = new FakeMedia();
    }

    public function testStoresAnUploadThroughTheMediaDirectoryUnderARandomName(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'furman');
        file_put_contents($source, 'content');
        $storage = $this->storage();

        try {
            $result = $storage->store($source);

            self::assertMatchesRegularExpression('~^[0-9a-f]{2}/[0-9a-f]{32}\.pdf$~', $result['path']);
            self::assertSame(7, $result['size']);
            self::assertSame(hash('sha256', 'content'), $result['sha256']);
            $target = 'furman/documents/' . $result['path'];
            self::assertSame($target, $storage->mediaPath($result['path']));
            self::assertSame([$target => 'content'], $this->media->files);
            self::assertSame([dirname($target)], $this->media->directories);
            self::assertTrue($storage->exists($result['path']));
            self::assertFileExists($source);
            self::assertNotSame($result['path'], $storage->store($source)['path']);
            self::assertCount(2, $this->media->files, 'Earlier files are kept');
        } finally {
            unlink($source);
        }
    }

    public function testFailsWhenNothingArrives(): void
    {
        $this->media->arrives = -1;

        $this->expectExceptionMessage('The file cannot be stored.');
        $this->storage()->storeContent('content');
    }

    public function testFailsWhenTheFileArrivesIncomplete(): void
    {
        $this->media->arrives = 3;

        $this->expectExceptionMessage('The file cannot be stored.');
        $this->storage()->storeContent('content');
    }

    public function testFailsWhenTheSourceCannotBeRead(): void
    {
        $this->expectExceptionMessage('The source file cannot be read.');
        $this->storage()->store(sys_get_temp_dir() . '/furman_missing_' . bin2hex(random_bytes(8)));
    }

    public function testRejectsInvalidPaths(): void
    {
        $storage = $this->storage();
        $valid = 'ab/' . str_repeat('a', 32) . '.pdf';
        self::assertFalse($storage->exists($valid));
        self::assertFalse($storage->exists('../secret.pdf'));

        $this->expectException(\InvalidArgumentException::class);
        $storage->mediaPath($valid . "\n");
    }

    private function storage(): Storage
    {
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($this->media);
        $filesystem->method('getDirectoryWrite')->willReturn($this->media);

        return new Storage($filesystem);
    }
}
