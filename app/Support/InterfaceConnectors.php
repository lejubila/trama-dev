<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Connectors offered by the interface forms. The column is free text (imports
 * and templates may bring others), so a value already in use is always offered
 * too: otherwise the select would look empty.
 */
final class InterfaceConnectors
{
    /** @var list<string> */
    public const COMMON = [
        'rj45', 'rj11',
        'sc', 'lc', 'st', 'mpo', 'e2000',
        'sfp', 'sfp+', 'sfp28', 'qsfp', 'qsfp28', 'qsfp-dd', 'osfp',
        'schuko', 'c13', 'c14', 'c19', 'c20',
    ];

    /**
     * @param  array<int, string|null>  $inUse
     * @return list<string>
     */
    public static function options(array $inUse = []): array
    {
        $extra = array_filter($inUse, fn (?string $c): bool => $c !== null && $c !== '');

        return array_values(array_unique([...self::COMMON, ...$extra]));
    }
}
