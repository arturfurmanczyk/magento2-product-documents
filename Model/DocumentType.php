<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Model;

/**
 * The built-in types, used while no types are configured.
 */
final class DocumentType
{
    public const SDS = 'sds';
    public const LABEL = 'label';
    public const MANUAL = 'manual';
    public const OTHER = 'other';

    /**
     * @return array<string, string> code => English label
     */
    public static function options(): array
    {
        return [
            self::SDS => 'Safety data sheet',
            self::LABEL => 'Label',
            self::MANUAL => 'Instructions',
            self::OTHER => 'Other',
        ];
    }
}
