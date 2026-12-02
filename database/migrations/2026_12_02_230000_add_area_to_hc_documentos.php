<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4b.2 — Valoracion inicial por area (REH-01). Aditivo: columna nueva y nullable en hc_documentos.
 * Solo los documentos de tipo `valoracion_area` la llenan; el resto queda en null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hc_documentos', function (Blueprint $table) {
            $table->foreignId('area_id')->nullable()->after('episodio_id')->constrained('areas_intervencion')->restrictOnDelete();
            $table->index(['episodio_id', 'tipo', 'area_id']);
        });
    }

    public function down(): void
    {
        Schema::table('hc_documentos', function (Blueprint $table) {
            $table->dropIndex(['episodio_id', 'tipo', 'area_id']);
            $table->dropConstrainedForeignId('area_id');
        });
    }
};
