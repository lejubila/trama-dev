<?php

declare(strict_types=1);

namespace App\Services\Templates\Package;

use App\Enums\EquipmentType;
use App\Enums\InterfaceMedia;
use App\Enums\InterfacePoe;
use App\Enums\InterfaceType;
use App\Enums\InterfaceVlanMode;
use Illuminate\Validation\Rule;

/**
 * Shape of a template package (`*.trama-templates.zip`), shared by exporter
 * and reader so they can't drift apart:
 *
 *   manifest.json  { format, schema_version, app_version, exported_at,
 *                    templates: [ {uuid, revision, name, …, icon, interfaces: [...]} ] }
 *   icons/<uuid>.<ext>
 *
 * No database ids and no tenant: a package must make sense on any
 * installation. Interfaces reference their carrier port by NAME.
 */
final class TemplatePackageSchema
{
    public const FORMAT = 'trama-equipment-templates';

    public const SCHEMA_VERSION = 1;

    public const MANIFEST = 'manifest.json';

    public const ICON_DIR = 'icons';

    public const MAX_TEMPLATES = 500;

    public const MAX_INTERFACES = 512;

    public const MAX_MANIFEST_BYTES = 10 * 1024 * 1024;

    public const MAX_ICON_BYTES = 1024 * 1024;

    /** Upload limit for the package file, in kilobytes (validation rule). */
    public const MAX_UPLOAD_KB = 20 * 1024;

    /** @var list<string> */
    public const ICON_EXTENSIONS = ['svg', 'png', 'jpg', 'jpeg', 'gif', 'webp'];

    /**
     * Validation rules for ONE template entry of the manifest.
     *
     * @return array<string, mixed>
     */
    public static function templateRules(): array
    {
        return [
            'uuid' => 'required|uuid',
            'revision' => 'required|integer|min:1|max:1000000',
            'name' => 'required|string|max:120',
            'type' => ['required', 'string', Rule::enum(EquipmentType::class)],
            'vendor' => 'nullable|string|max:80',
            'model' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:5000',
            'position_u_height' => 'required|integer|min:1|max:60',
            'mounted' => 'required|boolean',
            'custom_fields' => 'nullable|array',
            'icon' => 'nullable|string|max:120',
            'interfaces' => 'present|array|max:'.self::MAX_INTERFACES,
            'interfaces.*.name' => 'required|string|max:80|distinct',
            'interfaces.*.type' => ['required', 'string', Rule::enum(InterfaceType::class)],
            'interfaces.*.speed_mbps' => 'nullable|integer|min:0|max:10000000',
            'interfaces.*.media' => ['required', 'string', Rule::enum(InterfaceMedia::class)],
            'interfaces.*.connector' => 'nullable|string|max:20',
            'interfaces.*.poe' => ['nullable', 'string', Rule::enum(InterfacePoe::class)],
            'interfaces.*.vlan_mode' => ['nullable', 'string', Rule::enum(InterfaceVlanMode::class)],
            'interfaces.*.vlan_default' => 'nullable|integer|min:1|max:4094',
            'interfaces.*.vlans_allowed' => 'nullable|array|max:4094',
            'interfaces.*.vlans_allowed.*' => 'integer|min:1|max:4094',
            'interfaces.*.description' => 'nullable|string|max:255',
            'interfaces.*.backed_by' => 'nullable|string|max:80',
        ];
    }

    public static function iconEntry(string $uuid, string $extension): string
    {
        return self::ICON_DIR.'/'.$uuid.'.'.$extension;
    }
}
