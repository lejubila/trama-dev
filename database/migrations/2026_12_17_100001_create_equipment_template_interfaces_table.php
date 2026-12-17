<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No tenant_id: a template interface is reachable only through its
        // template, which carries the (possibly NULL = global) tenant.
        Schema::create('equipment_template_interfaces', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('equipment_template_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('type', 20);
            $t->integer('index')->default(0);
            $t->integer('speed_mbps')->nullable();
            $t->string('media', 20);
            $t->string('connector', 20)->nullable();
            $t->string('vlan_mode', 20)->nullable();
            $t->smallInteger('vlan_default')->nullable();
            $t->jsonb('vlans_allowed')->nullable();
            $t->string('poe', 10)->default('none');
            $t->string('description', 255)->nullable();
            // VLAN sub-interface carried by another port of the same template.
            $t->foreignId('backed_by_template_interface_id')
                ->nullable()
                ->constrained('equipment_template_interfaces')
                ->nullOnDelete();
            $t->timestamps();

            $t->unique(['equipment_template_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_template_interfaces');
    }
};
