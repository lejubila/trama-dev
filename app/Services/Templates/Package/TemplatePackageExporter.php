<?php

declare(strict_types=1);

namespace App\Services\Templates\Package;

use App\Models\EquipmentTemplate;
use App\Models\EquipmentTemplateInterface;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Writes one or more templates to a package zip and returns its temporary
 * path (the caller streams and deletes it).
 */
class TemplatePackageExporter
{
    /**
     * @param  iterable<EquipmentTemplate>  $templates
     */
    public function export(iterable $templates): string
    {
        $path = tempnam(sys_get_temp_dir(), 'trama-templates-');
        if ($path === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot write the package.');
        }

        $entries = [];
        $disk = Storage::disk('public');
        foreach ($templates as $template) {
            $icon = null;
            if ($template->icon_path !== null && $disk->exists($template->icon_path)) {
                $ext = strtolower(pathinfo($template->icon_path, PATHINFO_EXTENSION));
                if (in_array($ext, TemplatePackageSchema::ICON_EXTENSIONS, true)) {
                    $icon = TemplatePackageSchema::iconEntry($template->uuid, $ext);
                    $zip->addFromString($icon, (string) $disk->get($template->icon_path));
                }
            }
            $entries[] = $this->describe($template, $icon);
        }

        $manifest = [
            'format' => TemplatePackageSchema::FORMAT,
            'schema_version' => TemplatePackageSchema::SCHEMA_VERSION,
            'app_version' => config('app.version'),
            'exported_at' => now()->toIso8601String(),
            'templates' => $entries,
        ];
        $zip->addFromString(
            TemplatePackageSchema::MANIFEST,
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );
        $zip->close();

        return $path;
    }

    /**
     * The manifest entry of a template. Public: the importer compares it
     * with an incoming entry to spot templates that are already identical.
     *
     * @return array<string, mixed>
     */
    public function describe(EquipmentTemplate $template, ?string $icon = null): array
    {
        $interfaces = $template->interfaces()->with('backedBy')->get();

        return [
            'uuid' => $template->uuid,
            'revision' => $template->revision,
            'name' => $template->name,
            'type' => $template->type->value,
            'vendor' => $template->vendor,
            'model' => $template->model,
            'description' => $template->description,
            'position_u_height' => $template->position_u_height,
            'mounted' => $template->mounted,
            // An empty PHP array would encode as [] instead of {}.
            'custom_fields' => (object) ($template->custom_fields ?? []),
            'icon' => $icon,
            'interfaces' => $interfaces->map(fn (EquipmentTemplateInterface $if): array => [
                'name' => $if->name,
                'type' => $if->type->value,
                'speed_mbps' => $if->speed_mbps,
                'media' => $if->media->value,
                'connector' => $if->connector,
                'poe' => $if->poe->value,
                'vlan_mode' => $if->vlan_mode?->value,
                'vlan_default' => $if->vlan_default,
                'vlans_allowed' => $if->vlans_allowed,
                'description' => $if->description,
                'backed_by' => $if->backedBy?->name,
            ])->values()->all(),
        ];
    }
}
