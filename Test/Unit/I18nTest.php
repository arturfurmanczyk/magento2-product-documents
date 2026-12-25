<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit;

use PHPUnit\Framework\TestCase;

final class I18nTest extends TestCase
{
    private const CSV_FILES = [
        'i18n/en_US.csv',
        'i18n/de_DE.csv',
        'i18n/pl_PL.csv',
    ];

    public function testEveryTranslatableStringIsInEveryCsv(): void
    {
        $root = dirname(__DIR__, 2);
        $strings = $this->collectStrings($root);
        self::assertNotEmpty($strings);

        foreach (self::CSV_FILES as $csv) {
            $path = $root . '/' . $csv;
            self::assertFileExists($path);
            $missing = array_values(array_diff($strings, $this->csvKeys($path)));
            self::assertSame([], $missing, 'Missing in ' . $csv);
        }
    }

    /**
     * @return string[]
     */
    private function collectStrings(string $root): array
    {
        $found = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (preg_match('#^(Test|i18n|vendor)/#', $relative) || !preg_match('/\.(php|phtml|xml)$/', $relative)) {
                continue;
            }

            $content = (string) file_get_contents($file->getPathname());
            $matches = [];

            // __('...') calls
            preg_match_all('/__\(\s*\'([^\'\\\\]*)\'/', $content, $matches);
            $found = array_merge($found, $matches[1]);

            // <label>...</label> and <comment>...</comment>
            preg_match_all('#<(label|comment)>([^<]*)</\1>#', $content, $matches);
            $found = array_merge($found, $matches[2]);

            // title="..." attributes
            preg_match_all('/\btitle="([^"]*)"/', $content, $matches);
            $found = array_merge($found, $matches[1]);
        }

        $found = array_map('trim', $found);

        return array_values(array_unique(array_filter($found, static fn (string $s): bool => $s !== '')));
    }

    /**
     * @return string[]
     */
    private function csvKeys(string $path): array
    {
        $keys = [];
        $handle = fopen($path, 'rb');
        self::assertNotFalse($handle, $path);

        while (($row = fgetcsv($handle)) !== false) {
            if (isset($row[0]) && $row[0] !== '') {
                $keys[] = $row[0];
            }
        }
        fclose($handle);

        return $keys;
    }
}
