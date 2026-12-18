<?php

declare(strict_types=1);

namespace App\Support;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allow-list sanitizer for every SVG the app stores: uploads, template
 * packages and customer archives.
 *
 * An SVG is an XML document that can carry scripts, event handlers and
 * external links; served from /storage it would run on our origin. Only
 * plain drawing elements and presentation attributes survive; links are
 * kept only as in-document fragment references ("#id").
 *
 * Written in-house: the common PHP library for this is GPL, which doesn't
 * mix with this project's Apache 2.0 licence.
 */
final class SvgSanitizer
{
    private const MAX_BYTES = 1_048_576;

    private const ELEMENTS = [
        'svg', 'g', 'defs', 'title', 'desc', 'symbol', 'use',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'lineargradient', 'radialgradient', 'stop',
        'clippath', 'mask', 'pattern',
    ];

    private const ATTRIBUTES = [
        'id', 'class', 'viewbox', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2',
        'cx', 'cy', 'r', 'rx', 'ry', 'd', 'points', 'transform', 'preserveaspectratio',
        'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity',
        'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset',
        'stroke-miterlimit', 'opacity', 'color', 'clip-path', 'clip-rule', 'mask',
        'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform',
        'patternunits', 'patterntransform', 'fx', 'fy', 'spreadmethod', 'clippathunits',
        'maskunits', 'font-family', 'font-size', 'font-weight', 'font-style',
        'text-anchor', 'dominant-baseline', 'letter-spacing', 'dx', 'dy', 'visibility',
        'display', 'version', 'xmlns', 'href', 'xlink:href', 'style',
    ];

    /**
     * Returns the cleaned SVG, or null when the input isn't a usable SVG.
     */
    public static function sanitize(string $svg): ?string
    {
        if ($svg === '' || strlen($svg) > self::MAX_BYTES) {
            return null;
        }
        // Entities are how expansion / XXE attacks get in: refuse any internal
        // subset. A plain public DOCTYPE (as Illustrator/Inkscape write it) is
        // harmless and simply dropped.
        if (preg_match('/<!ENTITY/i', $svg) === 1) {
            return null;
        }
        $svg = (string) preg_replace('/<!DOCTYPE[^\[>]*>/i', '', $svg);
        if (stripos($svg, '<!DOCTYPE') !== false) {
            return null;
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->documentElement;
        if (! $loaded || $root === null || strtolower($root->localName ?? '') !== 'svg') {
            return null;
        }

        self::clean($root);

        $out = $doc->saveXML($root);

        return $out !== false ? $out : null;
    }

    private static function clean(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes ?? []) as $attr) {
            /** @var DOMAttr $attr */
            if (! self::allowedAttribute($attr)) {
                $element->removeAttributeNode($attr);
            }
        }

        foreach (iterator_to_array($element->childNodes) as $child) {
            /** @var DOMNode $child */
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->localName ?? '');
                if (in_array($tag, self::ELEMENTS, true)) {
                    self::clean($child);
                } elseif ($tag === 'a') {
                    // A link is only a wrapper: keep what it draws, lose the link.
                    while ($child->firstChild !== null) {
                        $element->insertBefore($child->firstChild, $child);
                    }
                    $element->removeChild($child);
                    self::clean($element);

                    return;
                } else {
                    $element->removeChild($child);
                }
            } elseif (! in_array($child->nodeType, [XML_TEXT_NODE, XML_CDATA_SECTION_NODE], true)) {
                // Comments, processing instructions, entity references…
                $element->removeChild($child);
            } elseif ($child->nodeType === XML_CDATA_SECTION_NODE) {
                // CDATA only matters inside <style>/<script>, which are gone.
                $element->removeChild($child);
            }
        }
    }

    private static function allowedAttribute(DOMAttr $attr): bool
    {
        $name = strtolower($attr->nodeName);
        if (! in_array($name, self::ATTRIBUTES, true)) {
            return false;
        }

        $value = (string) $attr->value;
        if ($name === 'href' || $name === 'xlink:href') {
            return str_starts_with($value, '#');
        }

        // Presentation values can reference resources through url(...): keep
        // only in-document fragments, and no legacy script vectors.
        $lower = strtolower(preg_replace('/\s+/', '', $value) ?? '');
        if (str_contains($lower, 'javascript:') || str_contains($lower, 'expression(') || str_contains($lower, '@import')) {
            return false;
        }
        if (preg_match_all('/url\(([^)]*)\)/', $lower, $m) > 0) {
            foreach ($m[1] as $target) {
                if (! str_starts_with(trim($target, '\'"'), '#')) {
                    return false;
                }
            }
        }

        return true;
    }
}
