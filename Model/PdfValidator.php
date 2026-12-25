<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model;

/**
 * Checks the content of a file, never the type declared by the browser.
 */
class PdfValidator
{
    private const TAIL_BYTES = 1024;

    /**
     * @return string|null English error message (translatable), null when the file is accepted
     */
    public function validate(string $path, string $originalName, int $maxBytes): ?string
    {
        if (!is_file($path) || !is_readable($path)) {
            return 'The file cannot be read.';
        }
        if (preg_match('/\.pdf\z/i', $originalName) !== 1) {
            return 'The file name must end with .pdf.';
        }

        clearstatcache(true, $path);
        // Checked before reading: the whole file is held in memory.
        if ((int)filesize($path) > $maxBytes) {
            return 'The file is too large.';
        }

        $content = file_get_contents($path);

        return $content === false
            ? 'The file cannot be read.'
            : $this->validateContent($content, $originalName, $maxBytes);
    }

    /**
     * The same checks for content that has already been read.
     *
     * @return string|null English error message (translatable), null when the content is accepted
     */
    public function validateContent(string $content, string $originalName, int $maxBytes): ?string
    {
        if (preg_match('/\.pdf\z/i', $originalName) !== 1) {
            return 'The file name must end with .pdf.';
        }
        if ($content === '') {
            return 'The file is empty.';
        }
        if (strlen($content) > $maxBytes) {
            return 'The file is too large.';
        }
        if (!str_starts_with($content, '%PDF-')) {
            return 'The file is not a PDF document.';
        }
        if (!str_contains(substr($content, -self::TAIL_BYTES), '%%EOF')) {
            return 'The PDF file is incomplete or damaged.';
        }

        // PDF names may hide characters as #xx. Every script action needs the name /JavaScript.
        $decoded = preg_replace_callback(
            '/#([0-9a-f]{2})/i',
            static fn (array $match): string => chr((int)hexdec($match[1])),
            $content
        );
        if (preg_match('~/(?:JavaScript|Launch)(?![A-Za-z0-9])~', $decoded ?? $content) === 1) {
            return 'The PDF file must not contain JavaScript or launch actions.';
        }

        return null;
    }
}
