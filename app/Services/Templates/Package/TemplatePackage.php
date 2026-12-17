<?php

declare(strict_types=1);

namespace App\Services\Templates\Package;

/**
 * A package read and validated by TemplatePackageReader. Everything in here
 * has passed validation: enum values, sizes, references, icon contents.
 */
final class TemplatePackage
{
    /**
     * @param  list<array<string, mixed>>  $templates  manifest entries
     * @param  array<string, array{ext: string, bytes: string}>  $icons  by template uuid
     * @param  list<string>  $warnings  problems that didn't stop the read (e.g. a dropped icon)
     */
    public function __construct(
        public readonly array $templates,
        public readonly array $icons,
        public readonly ?string $appVersion,
        public readonly ?string $exportedAt,
        public readonly array $warnings = [],
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $uuid): ?array
    {
        foreach ($this->templates as $entry) {
            if ($entry['uuid'] === $uuid) {
                return $entry;
            }
        }

        return null;
    }
}
