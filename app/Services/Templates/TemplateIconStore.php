<?php

declare(strict_types=1);

namespace App\Services\Templates;

use App\Support\ImageUploadStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Template icons live outside the per-tenant icon folders: a global template
 * belongs to no tenant. Every template owns its own file (copies duplicate
 * it), so deleting one template never breaks another.
 */
final class TemplateIconStore
{
    public const DIR = 'templates/icons';

    public function store(UploadedFile $file, ?string $previous = null): string
    {
        $path = ImageUploadStore::store($file, self::DIR, 'iconUpload');
        $this->delete($previous !== $path ? $previous : null);

        return $path;
    }

    /**
     * Copies an icon (of a device or another template) into the template
     * folder. Null when the source is missing on disk.
     */
    public function copy(?string $source): ?string
    {
        $disk = Storage::disk('public');
        if ($source === null || $source === '' || ! $disk->exists($source)) {
            return null;
        }

        $ext = pathinfo($source, PATHINFO_EXTENSION);
        $path = self::DIR.'/'.Str::random(40).($ext !== '' ? ".{$ext}" : '');
        $disk->copy($source, $path);

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk('public')->delete($path);
        }
    }
}
