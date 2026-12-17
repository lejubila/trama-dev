<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $t): void {
            // Traceability only: a device is a copy of its template, so
            // deleting the template must leave the device untouched.
            $t->foreignId('template_id')
                ->nullable()
                ->after('type')
                ->constrained('equipment_templates')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('equipment', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('template_id');
        });
    }
};
