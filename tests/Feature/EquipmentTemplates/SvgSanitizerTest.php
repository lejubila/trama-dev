<?php

declare(strict_types=1);

use App\Support\SvgSanitizer;

it('keeps a plain drawing', function (): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><g fill="#333"><rect x="1" y="2" width="20" height="8" rx="1"/><path d="M0 0L10 10"/></g></svg>';

    $out = SvgSanitizer::sanitize($svg);

    expect($out)->toContain('<rect')->toContain('d="M0 0L10 10"')->toContain('viewBox="0 0 24 24"');
});

it('removes scripts, event handlers and foreign objects', function (): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)">'
        .'<script>alert(2)</script>'
        .'<rect width="1" height="1" onclick="alert(3)"/>'
        .'<foreignObject><iframe src="https://evil.test"/></foreignObject>'
        .'<a href="javascript:alert(4)"><circle r="1"/></a>'
        .'</svg>';

    $out = (string) SvgSanitizer::sanitize($svg);

    expect($out)->not->toContain('alert')
        ->not->toContain('script')
        ->not->toContain('onload')
        ->not->toContain('foreignObject')
        ->not->toContain('iframe')
        ->toContain('<rect');
});

it('keeps fragment links and drops external ones', function (): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
        .'<defs><linearGradient id="g"><stop offset="0" stop-color="red"/></linearGradient></defs>'
        .'<rect fill="url(#g)" width="1" height="1"/>'
        .'<rect fill="url(https://evil.test/x.svg#a)" width="1" height="1"/>'
        .'<use xlink:href="#g"/><use href="https://evil.test/sprite.svg#icon"/>'
        .'<rect style="fill:url(javascript:alert(1))" width="1" height="1"/>'
        .'</svg>';

    $out = (string) SvgSanitizer::sanitize($svg);

    expect($out)->toContain('url(#g)')
        ->toContain('xlink:href="#g"')
        ->not->toContain('evil.test')
        ->not->toContain('javascript');
});

it('refuses DTDs, entities, non-SVG and broken XML', function (string $input): void {
    expect(SvgSanitizer::sanitize($input))->toBeNull();
})->with([
    'doctype' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg>&x;</svg>'],
    'html' => ['<html><body>hi</body></html>'],
    'broken' => ['<svg><rect></svg'],
    'empty' => [''],
]);

it('accepts the public DOCTYPE editors write but refuses an internal subset', function (): void {
    $public = '<?xml version="1.0"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>';
    $subset = '<!DOCTYPE svg [<!ELEMENT svg ANY>]><svg xmlns="http://www.w3.org/2000/svg"/>';

    expect(SvgSanitizer::sanitize($public))->toContain('<rect')->not->toContain('DOCTYPE')
        ->and(SvgSanitizer::sanitize($subset))->toBeNull();
});

it('unwraps links, keeping what they draw', function (): void {
    $out = SvgSanitizer::sanitize('<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:x()"><g><a href="https://evil"><rect width="1" height="1" onclick="x()"/></a></g></a></svg>');

    expect($out)->toContain('<g><rect width="1" height="1"/></g>')->not->toContain('<a')->not->toContain('evil');
});
