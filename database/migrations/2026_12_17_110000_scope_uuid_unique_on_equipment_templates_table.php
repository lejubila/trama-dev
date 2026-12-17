<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The uuid identifies a template across installations, so the same package
 * may be imported both among the globals and into one or more tenants: it
 * must be unique per scope (like the name), not across the whole table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment_templates', function (Blueprint $t): void {
            $t->dropUnique(['uuid']);
            $t->index('uuid');
        });

        DB::statement('CREATE UNIQUE INDEX equipment_templates_global_uuid_unique ON equipment_templates (uuid) WHERE tenant_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX equipment_templates_tenant_uuid_unique ON equipment_templates (tenant_id, uuid) WHERE tenant_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS equipment_templates_tenant_uuid_unique');
        DB::statement('DROP INDEX IF EXISTS equipment_templates_global_uuid_unique');

        Schema::table('equipment_templates', function (Blueprint $t): void {
            $t->dropIndex(['uuid']);
            $t->unique('uuid');
        });
    }
};
