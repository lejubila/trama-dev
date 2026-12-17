<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment_templates', function (Blueprint $t): void {
            $t->id();
            // Stable across installations: an imported package recognises a
            // template it already brought in by uuid, not by name.
            $t->uuid('uuid')->unique();
            // NULL = global template, visible from every tenant.
            $t->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('type', 30);
            $t->string('vendor', 80)->nullable();
            $t->string('model', 80)->nullable();
            $t->text('description')->nullable();
            $t->unsignedSmallInteger('position_u_height')->default(1);
            $t->boolean('mounted')->default(true);
            $t->jsonb('custom_fields')->default('{}');
            $t->string('icon_path')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->string('source', 20)->default('local');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index('tenant_id');
            $t->index('type');
        });

        // Same pattern as device_icons: a plain UNIQUE(tenant_id, name) would
        // not catch duplicate global names, since NULLs never collide.
        DB::statement('CREATE UNIQUE INDEX equipment_templates_global_name_unique ON equipment_templates (name) WHERE tenant_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX equipment_templates_tenant_name_unique ON equipment_templates (tenant_id, name) WHERE tenant_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS equipment_templates_tenant_name_unique');
        DB::statement('DROP INDEX IF EXISTS equipment_templates_global_name_unique');
        Schema::dropIfExists('equipment_templates');
    }
};
