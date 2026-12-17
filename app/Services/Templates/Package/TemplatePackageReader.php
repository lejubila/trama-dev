<?php

declare(strict_types=1);

namespace App\Services\Templates\Package;

use App\Enums\InterfaceType;
use App\Support\SvgSanitizer;
use Illuminate\Support\Facades\Validator;
use ZipArchive;

/**
 * Opens a template package and validates ALL of it before anything is
 * written: a package may come from anyone, so nothing in it is trusted.
 */
class TemplatePackageReader
{
    /** Ceiling on what the zip may expand to (zip-bomb guard). */
    private const MAX_TOTAL_BYTES = 50 * 1024 * 1024;

    private const RASTER_TYPES = [
        'png' => IMAGETYPE_PNG,
        'jpg' => IMAGETYPE_JPEG,
        'jpeg' => IMAGETYPE_JPEG,
        'gif' => IMAGETYPE_GIF,
        'webp' => IMAGETYPE_WEBP,
    ];

    public function read(string $path): TemplatePackage
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidTemplatePackageException(__('templates.pkg_err_not_zip'));
        }

        try {
            $this->guardSize($zip);
            $manifest = $this->manifest($zip);
            $templates = $this->templates($manifest);
            $warnings = [];
            $icons = $this->icons($zip, $templates, $warnings);
        } finally {
            $zip->close();
        }

        return new TemplatePackage(
            templates: $templates,
            icons: $icons,
            appVersion: is_string($manifest['app_version'] ?? null) ? $manifest['app_version'] : null,
            exportedAt: is_string($manifest['exported_at'] ?? null) ? $manifest['exported_at'] : null,
            warnings: $warnings,
        );
    }

    private function guardSize(ZipArchive $zip): void
    {
        if ($zip->numFiles > TemplatePackageSchema::MAX_TEMPLATES + 1) {
            throw new InvalidTemplatePackageException(__('templates.pkg_err_too_big'));
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $total += $stat !== false ? (int) $stat['size'] : 0;
        }
        if ($total > self::MAX_TOTAL_BYTES) {
            throw new InvalidTemplatePackageException(__('templates.pkg_err_too_big'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(ZipArchive $zip): array
    {
        $stat = $zip->statName(TemplatePackageSchema::MANIFEST);
        if ($stat === false) {
            throw new InvalidTemplatePackageException(__('templates.pkg_err_no_manifest'));
        }
        if ($stat['size'] > TemplatePackageSchema::MAX_MANIFEST_BYTES) {
            throw new InvalidTemplatePackageException(__('templates.pkg_err_too_big'));
        }

        $data = json_decode((string) $zip->getFromName(TemplatePackageSchema::MANIFEST), true);
        if (! is_array($data) || ($data['format'] ?? null) !== TemplatePackageSchema::FORMAT) {
            throw new InvalidTemplatePackageException(__('templates.pkg_err_format'));
        }

        $version = $data['schema_version'] ?? null;
        if (! is_int($version) || $version < 1) {
            throw new InvalidTemplatePackageException(__('templates.pkg_err_format'));
        }
        if ($version > TemplatePackageSchema::SCHEMA_VERSION) {
            throw new InvalidTemplatePackageException(__('templates.pkg_err_newer', ['version' => $version]));
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return list<array<string, mixed>>
     */
    private function templates(array $manifest): array
    {
        $templates = $manifest['templates'] ?? null;
        if (! is_array($templates) || ! array_is_list($templates) || $templates === []) {
            throw new InvalidTemplatePackageException(__('templates.pkg_err_empty'));
        }
        if (count($templates) > TemplatePackageSchema::MAX_TEMPLATES) {
            throw new InvalidTemplatePackageException(__('templates.pkg_err_too_many', ['max' => TemplatePackageSchema::MAX_TEMPLATES]));
        }

        $uuids = [];
        $names = [];
        $out = [];
        foreach ($templates as $i => $entry) {
            $label = is_array($entry) && is_string($entry['name'] ?? null) ? $entry['name'] : '#'.($i + 1);
            if (! is_array($entry)) {
                throw new InvalidTemplatePackageException(__('templates.pkg_err_entry', ['template' => $label, 'error' => 'not an object']));
            }

            $validator = Validator::make($entry, TemplatePackageSchema::templateRules());
            if ($validator->fails()) {
                throw new InvalidTemplatePackageException(__('templates.pkg_err_entry', [
                    'template' => $label,
                    'error' => $validator->errors()->first(),
                ]));
            }
            $entry = $this->normalizeEntry($validator->validated());

            $uuid = strtolower($entry['uuid']);
            if (isset($uuids[$uuid]) || isset($names[$entry['name']])) {
                throw new InvalidTemplatePackageException(__('templates.pkg_err_duplicate', ['template' => $label]));
            }
            $uuids[$uuid] = true;
            $names[$entry['name']] = true;

            $this->checkBacking($entry, $label);
            $entry['uuid'] = $uuid;
            $out[] = $entry;
        }

        return $out;
    }

    /**
     * validated() drops nothing we need but keeps keys the user may have
     * omitted out; fill the optional ones so the importer can rely on them.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function normalizeEntry(array $entry): array
    {
        foreach (['vendor', 'model', 'description', 'icon'] as $key) {
            $entry[$key] ??= null;
        }
        // The rules accept "1"/1/true alike: settle on real types.
        $entry['revision'] = (int) $entry['revision'];
        $entry['position_u_height'] = (int) $entry['position_u_height'];
        $entry['mounted'] = filter_var($entry['mounted'], FILTER_VALIDATE_BOOLEAN);
        $entry['custom_fields'] = is_array($entry['custom_fields'] ?? null) ? $entry['custom_fields'] : [];
        $entry['interfaces'] = array_values(array_map(function (array $if): array {
            foreach (['speed_mbps', 'connector', 'poe', 'vlan_mode', 'vlan_default', 'vlans_allowed', 'description', 'backed_by'] as $key) {
                $if[$key] ??= null;
            }
            foreach (['speed_mbps', 'vlan_default'] as $key) {
                $if[$key] = $if[$key] !== null ? (int) $if[$key] : null;
            }
            if ($if['vlans_allowed'] !== null) {
                $vlans = array_values(array_unique(array_map('intval', $if['vlans_allowed'])));
                sort($vlans);
                $if['vlans_allowed'] = $vlans !== [] ? $vlans : null;
            }

            return $if;
        }, $entry['interfaces'] ?? []));

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function checkBacking(array $entry, string $label): void
    {
        $byName = [];
        foreach ($entry['interfaces'] as $if) {
            $byName[$if['name']] = $if['type'];
        }
        foreach ($entry['interfaces'] as $if) {
            $target = $if['backed_by'];
            if ($target === null) {
                continue;
            }
            if ($if['type'] !== InterfaceType::Virtual->value || $target === $if['name'] || ! isset($byName[$target])) {
                throw new InvalidTemplatePackageException(__('templates.pkg_err_backing', ['template' => $label, 'interface' => $if['name']]));
            }
        }
    }

    /**
     * Reads the icons the manifest points to. A bad icon doesn't sink the
     * package: it is dropped with a warning and the template imported
     * without it.
     *
     * @param  list<array<string, mixed>>  $templates
     * @param  list<string>  $warnings
     * @return array<string, array{ext: string, bytes: string}>
     */
    private function icons(ZipArchive $zip, array $templates, array &$warnings): array
    {
        $icons = [];
        foreach ($templates as $entry) {
            $icon = $entry['icon'];
            if ($icon === null) {
                continue;
            }

            $ext = strtolower(pathinfo($icon, PATHINFO_EXTENSION));
            // The entry name is dictated by the schema, so no path from the
            // package is ever used as-is.
            if (! in_array($ext, TemplatePackageSchema::ICON_EXTENSIONS, true)
                || $icon !== TemplatePackageSchema::iconEntry($entry['uuid'], $ext)) {
                $warnings[] = $this->iconWarning($entry['name']);

                continue;
            }

            $stat = $zip->statName($icon);
            if ($stat === false || $stat['size'] > TemplatePackageSchema::MAX_ICON_BYTES) {
                $warnings[] = $this->iconWarning($entry['name']);

                continue;
            }

            $bytes = $this->vetIcon((string) $zip->getFromName($icon), $ext);
            if ($bytes === null) {
                $warnings[] = $this->iconWarning($entry['name']);

                continue;
            }

            $icons[$entry['uuid']] = ['ext' => $ext === 'jpeg' ? 'jpg' : $ext, 'bytes' => $bytes];
        }

        return $icons;
    }

    private function iconWarning(string $template): string
    {
        $message = __('templates.pkg_warn_icon', ['template' => $template]);

        return is_string($message) ? $message : "{$template}: invalid icon";
    }

    private function vetIcon(string $bytes, string $ext): ?string
    {
        if ($ext === 'svg') {
            return SvgSanitizer::sanitize($bytes);
        }

        // A raster icon must really be the image type its name claims.
        $info = @getimagesizefromstring($bytes);

        return $info !== false && $info[2] === self::RASTER_TYPES[$ext] ? $bytes : null;
    }
}
