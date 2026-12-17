<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Cisco-style VLAN lists ("1, 60, 100-105"), shared by the interface form of
 * a device and the interface editor of a template.
 */
final class VlanList
{
    /**
     * Parses the list into a sorted, deduplicated array. Empty input gives
     * null. Throws InvalidArgumentException (translated message) on any
     * malformed token: non-numeric, out of 1-4094, or a descending range.
     *
     * @return list<int>|null
     */
    public static function parse(string $text): ?array
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        $out = [];
        foreach (explode(',', $text) as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }

            if (str_contains($token, '-')) {
                $parts = explode('-', $token, 2);
                $from = trim($parts[0]);
                $to = trim($parts[1]);
                if (! ctype_digit($from) || ! ctype_digit($to)) {
                    throw new InvalidArgumentException(__('equipment.err_vlan_range', ['token' => $token]));
                }
                $from = (int) $from;
                $to = (int) $to;
                if ($from < 1 || $to < 1 || $from > 4094 || $to > 4094) {
                    throw new InvalidArgumentException(__('equipment.err_vlan_out_of_range', ['token' => $token]));
                }
                if ($from > $to) {
                    throw new InvalidArgumentException(__('equipment.err_vlan_inverted', ['token' => $token]));
                }
                for ($v = $from; $v <= $to; $v++) {
                    $out[$v] = true;
                }
            } else {
                if (! ctype_digit($token)) {
                    throw new InvalidArgumentException(__('equipment.err_vlan_token', ['token' => $token]));
                }
                $v = (int) $token;
                if ($v < 1 || $v > 4094) {
                    throw new InvalidArgumentException(__('equipment.err_vlan_out_of_range', ['token' => $token]));
                }
                $out[$v] = true;
            }
        }

        if ($out === []) {
            return null;
        }
        $vlans = array_keys($out);
        sort($vlans);

        return $vlans;
    }

    /**
     * Inverse of parse(): compacts [1,2,3,5,6] into "1-3, 5-6".
     *
     * @param  array<int, int|string>|null  $vlans
     */
    public static function format(?array $vlans): string
    {
        if ($vlans === null || $vlans === []) {
            return '';
        }
        $vlans = array_values(array_unique(array_map('intval', $vlans)));
        sort($vlans);

        $ranges = [];
        $start = $vlans[0];
        $prev = $start;
        foreach (array_slice($vlans, 1) as $v) {
            if ($v === $prev + 1) {
                $prev = $v;

                continue;
            }
            $ranges[] = $start === $prev ? (string) $start : $start.'-'.$prev;
            $start = $v;
            $prev = $v;
        }
        $ranges[] = $start === $prev ? (string) $start : $start.'-'.$prev;

        return implode(', ', $ranges);
    }
}
