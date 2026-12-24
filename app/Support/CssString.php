<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Free text as a CSS string literal, for `content` in a <style> element.
 */
final class CssString
{
    /**
     * Everything but plain letters and digits becomes a code point escape, so
     * no title can close the string, the rule or the <style> element.
     */
    public static function quote(string $text): string
    {
        $escaped = preg_replace_callback(
            '/[^A-Za-z0-9]/u',
            fn (array $m): string => sprintf('\\%06X', mb_ord($m[0], 'UTF-8')),
            mb_scrub($text, 'UTF-8'),
        );

        return '"'.$escaped.'"';
    }
}
