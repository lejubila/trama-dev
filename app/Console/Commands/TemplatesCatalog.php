<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EquipmentTemplate;
use App\Services\Templates\Package\TemplatePackageImporter;
use App\Services\Templates\Package\TemplatePackageReader;
use Illuminate\Console\Command;

/**
 * Installs the bundled device templates (database/equipment-templates) as
 * globals. Runs through the normal package import with its default choices,
 * so it can be repeated: templates edited from the UI are left alone.
 */
class TemplatesCatalog extends Command
{
    protected $signature = 'templates:catalog
        {packages?* : Packages to use, by name (default: all)}
        {--list : Only list the available packages}
        {--remove : Remove the catalogue templates that were never edited}
        {--path= : Directory of the packages (default: database/equipment-templates)}';

    protected $description = 'Install the bundled catalogue of device templates as global templates';

    public function handle(TemplatePackageReader $reader, TemplatePackageImporter $importer): int
    {
        $path = $this->option('path');
        $directory = is_string($path) && $path !== '' ? $path : database_path('equipment-templates');

        $files = [];
        foreach (glob($directory.'/*.trama-templates.zip') ?: [] as $file) {
            $files[basename($file, '.trama-templates.zip')] = $file;
        }

        /** @var list<string> $wanted */
        $wanted = (array) $this->argument('packages');
        if ($unknown = array_diff($wanted, array_keys($files))) {
            $this->error('Unknown package: '.implode(', ', $unknown).'. Available: '.implode(', ', array_keys($files)));

            return self::FAILURE;
        }
        if ($wanted !== []) {
            $files = array_intersect_key($files, array_flip($wanted));
        }
        if ($files === []) {
            $this->error("No packages in {$directory}.");

            return self::FAILURE;
        }

        foreach ($files as $name => $file) {
            $package = $reader->read($file);

            if ($this->option('list')) {
                $this->line(sprintf('%-28s %4d templates', $name, count($package->templates)));
            } elseif ($this->option('remove')) {
                $this->line("{$name}: {$this->remove($package->templates)} removed");
            } else {
                $s = $importer->import($package, null, [], null);
                $this->line("{$name}: {$s['created']} created, {$s['updated']} updated, {$s['skipped']} unchanged or kept");
            }
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function remove(array $entries): int
    {
        $revisions = array_column($entries, 'revision', 'uuid');
        $removed = 0;
        $templates = EquipmentTemplate::query()
            ->whereNull('tenant_id')
            ->whereIn('uuid', array_keys($revisions))
            ->get();

        foreach ($templates as $template) {
            if ($template->revision === (int) $revisions[$template->uuid]) {
                $template->delete();
                $removed++;
            }
        }

        return $removed;
    }
}
