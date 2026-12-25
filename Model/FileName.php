<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model;

/**
 * Download name of a document. Files are stored under random names, see Storage.
 */
class FileName
{
    private const MAX_LENGTH = 200;
    private const DEFAULT_NAME = 'document';

    /**
     * Returns a name without path and special characters that always ends with ".pdf".
     */
    public static function sanitize(string $name): string
    {
        if (preg_match('//u', $name) !== 1) {
            $name = (string)preg_replace('/[^\x20-\x7E]+/', '_', $name);
        }

        $name = (string)preg_replace('~^.*[/\\\\]~s', '', $name);
        $name = (string)preg_replace('/\.pdf\s*\z/i', '', $name);
        $name = (string)preg_replace('/[^\p{L}\p{M}\p{N} ._()-]+/u', '_', $name);
        $name = trim($name, ' ._-');
        if (preg_match('/^.{1,' . self::MAX_LENGTH . '}/u', $name, $match) !== 1) {
            return self::DEFAULT_NAME . '.pdf';
        }

        return rtrim($match[0], ' .') . '.pdf';
    }
}
