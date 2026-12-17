<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Names for bulk-created interfaces, shared by the device form and the
 * template editor.
 *
 * `%` in the pattern is replaced by the number ("Gi0/%" → Gi0/1, Gi0/2…);
 * without it the number is appended. `%%` is a literal percent sign. The pad
 * length is the digit count of the LARGEST number of the range, so
 * start=95/quantity=10 gives 095…104.
 */
final class BulkNames
{
    public const MAX = 256;

    /**
     * @return list<string>
     */
    public static function generate(string $pattern, int $start, int $quantity): array
    {
        $start = max(0, $start);
        $quantity = max(1, min(self::MAX, $quantity));
        $padLen = strlen((string) ($start + $quantity - 1));

        // Park `%%` under a sentinel before looking for a real placeholder.
        $sentinel = "\0";
        $template = str_replace('%%', $sentinel, $pattern);
        $hasPlaceholder = str_contains($template, '%');

        $names = [];
        for ($i = 0; $i < $quantity; $i++) {
            $num = str_pad((string) ($start + $i), $padLen, '0', STR_PAD_LEFT);
            $name = $hasPlaceholder ? str_replace('%', $num, $template) : $template.$num;
            $names[] = str_replace($sentinel, '%', $name);
        }

        return $names;
    }
}
