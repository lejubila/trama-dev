<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Port names short enough for a small box: "Gi1/0/24" becomes "24", unless
 * that would make two ports of the same device look alike.
 */
final class PortLabels
{
    /** Names up to this length are shown as they are. */
    private const FITS = 4;

    /**
     * @param  list<string>  $names  distinct port names of one device
     * @return array<string, string> name => label, all labels distinct
     */
    public static function shorten(array $names): array
    {
        $number = fn (string $n): string => mb_strlen($n) > self::FITS && preg_match('/\d+$/', $n, $m) === 1 ? $m[0] : $n;
        // "Gi1/0/1" and "Te1/0/1" share the number: keep the letters too.
        $prefixed = fn (string $n): string => preg_match('/^([A-Za-z]{1,2}).*?(\d+)$/', $n, $m) === 1 && mb_strlen($n) > self::FITS ? $m[1].$m[2] : $n;

        foreach ([$number, $prefixed] as $short) {
            $labels = array_map($short, $names);
            if (count(array_unique($labels)) === count($names)) {
                return array_combine($names, $labels);
            }
        }

        return array_combine($names, $names);
    }
}
