<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * The one way user images reach the public disk. Laravel's "image" rule lets
 * SVG through, and an SVG opened from /storage runs its scripts on our
 * origin: every SVG is stored only after sanitising.
 */
final class ImageUploadStore
{
    /**
     * @param  string  $field  form field to report an unusable SVG against
     *
     * @throws ValidationException
     */
    public static function store(UploadedFile $file, string $dir, string $field, string $disk = 'public'): string
    {
        if (! self::isSvg($file)) {
            return (string) $file->store($dir, $disk);
        }

        $clean = SvgSanitizer::sanitize((string) file_get_contents($file->getRealPath()));
        if ($clean === null) {
            throw ValidationException::withMessages([$field => __('validation.svg_unsafe')]);
        }

        $path = trim($dir, '/').'/'.pathinfo($file->hashName(), PATHINFO_FILENAME).'.svg';
        Storage::disk($disk)->put($path, $clean);

        return $path;
    }

    public static function isSvg(UploadedFile $file): bool
    {
        return in_array(strtolower($file->getClientOriginalExtension()), ['svg', 'svgz'], true)
            || in_array($file->getMimeType(), ['image/svg+xml', 'image/svg'], true);
    }
}
