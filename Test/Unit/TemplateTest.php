<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit;

use PHPUnit\Framework\TestCase;

class TemplateTest extends TestCase
{
    public function testTemplatesAvoidConstructsBrokenByTheMinifier(): void
    {
        $root = dirname(__DIR__, 2) . '/view';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        $checked = 0;

        foreach ($files as $file) {
            if ($file->getExtension() !== 'phtml') {
                continue;
            }
            $checked++;
            $source = (string)file_get_contents($file->getPathname());
            self::assertStringNotContainsString('<<<', $source, $file->getFilename() . ' uses heredoc');
        }

        self::assertGreaterThan(0, $checked);
    }
}
