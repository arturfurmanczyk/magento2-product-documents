<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit;

use PHPUnit\Framework\TestCase;

final class PackageTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $relative): array
    {
        $data = json_decode((string) file_get_contents($this->root . '/' . $relative), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data, $relative);

        return $data;
    }

    public function testComposerManifest(): void
    {
        $composer = $this->json('composer.json');

        self::assertSame('furman/module-product-documents', $composer['name']);
        self::assertSame('magento2-module', $composer['type']);
        self::assertSame('1.0.0', $composer['version']);
        self::assertSame('MIT', $composer['license']);
        self::assertSame('>=8.1', $composer['require']['php']);
        self::assertSame(['registration.php'], $composer['autoload']['files']);
        self::assertSame('', $composer['autoload']['psr-4']['Furman\\ProductDocuments\\']);
    }

    public function testLicenceFileIsMitWithCopyright(): void
    {
        $license = (string) file_get_contents($this->root . '/LICENSE');

        self::assertStringContainsString('MIT License', $license);
        self::assertStringContainsString('Copyright (c) 2026 Artur Furmańczyk', $license);
    }

    public function testEveryXmlFileParses(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS)
        );

        $count = 0;
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'xml') {
                continue;
            }
            $count++;
            $dom = new \DOMDocument();
            $loaded = $dom->loadXML((string) file_get_contents($file->getPathname()));
            self::assertTrue($loaded, 'Invalid XML: ' . $file->getPathname());
        }

        self::assertGreaterThan(0, $count);
    }

    public function testWhitelistContainsEveryTableAndColumn(): void
    {
        $schema = simplexml_load_file($this->root . '/etc/db_schema.xml');
        self::assertNotFalse($schema);
        $whitelist = $this->json('etc/db_schema_whitelist.json');

        foreach ($schema->table as $table) {
            $tableName = (string) $table['name'];
            self::assertArrayHasKey($tableName, $whitelist, 'Table missing from whitelist');
            self::assertArrayHasKey('column', $whitelist[$tableName]);

            foreach ($table->column as $column) {
                $columnName = (string) $column['name'];
                self::assertArrayHasKey(
                    $columnName,
                    $whitelist[$tableName]['column'],
                    "Column $tableName.$columnName missing from whitelist"
                );
            }
        }
    }
}
