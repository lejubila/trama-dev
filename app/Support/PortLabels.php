<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\NetworkInterface;

/**
 * Port names short enough for a small box: "Gi1/0/24" becomes "24", unless
 * that would make two ports of the same device look alike.
 */
final class PortLabels
{
    /** When every name is at most this long they are shown as they are. */
    private const FITS = 5;

    /**
     * @param  list<string>  $names  distinct port names of one device
     * @return array<string, string> name => label, all labels distinct
     */
    public static function shorten(array $names): array
    {
        if (max([0, ...array_map(mb_strlen(...), $names)]) <= self::FITS) {
            return array_combine($names, $names);
        }

        $number = fn (string $n): string => preg_match('/\d+$/', $n, $m) === 1 ? $m[0] : $n;
        // "Gi1/0/1" and "Te1/0/1" share the number: keep the letters too.
        $prefixed = fn (string $n): string => preg_match('/^([A-Za-z]{1,2}).*?(\d+)$/', $n, $m) === 1 ? $m[1].$m[2] : $n;

        foreach ([$number, $prefixed] as $short) {
            $labels = array_map($short, $names);
            if (count(array_unique($labels)) === count($names)) {
                return array_combine($names, $labels);
            }
        }

        return array_combine($names, $names);
    }

    /**
     * Order of the ports of a device. Many devices have index 0 on every
     * port: the name must decide. The two halves of a keystone share both:
     * front first.
     */
    public static function comparePorts(NetworkInterface $a, NetworkInterface $b): int
    {
        return (int) $a->index <=> (int) $b->index ?: self::compare($a->name, $b->name) ?: $a->isRear() <=> $b->isRear();
    }

    /**
     * Natural order: p2 before p10, and eth8 before eth09. strnatcasecmp()
     * alone reads "09" as a fraction and puts it before "1".
     */
    public static function compare(string $a, string $b): int
    {
        $plain = fn (string $n): string => (string) preg_replace('/(?<!\d)0+(?=\d)/', '', $n);

        return strnatcasecmp($plain($a), $plain($b)) ?: strcmp($a, $b);
    }
}
