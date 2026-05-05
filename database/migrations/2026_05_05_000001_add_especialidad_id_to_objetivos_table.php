<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vincula objetivos a una especialidad.
 *
 * `especialidad_id = null` → objetivo general (visible para todos).
 * `especialidad_id = X`    → solo lo ven los médicos de esa especialidad.
 *
 * `nullOnDelete()` evita huérfanos: si la especialidad se elimina,
 * el objetivo queda como general en vez de romper.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('objetivos', function (Blueprint $table): void {
            $table->foreignId('especialidad_id')
                ->nullable()
                ->after('descripcion')
                ->constrained('especialidades')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('objetivos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('especialidad_id');
        });
    }
};
