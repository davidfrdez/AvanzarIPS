<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4a.1 — Catalogos de identificacion y diagnostico. Solo crea tablas nuevas (aditivo).
 * Ninguno de los dos catalogos se borra: se desactiva con `activo`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_documento', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 10)->unique();
            $table->string('nombre')->unique();
            // Tipo para pacientes sin documento (N9/PAC-09): el sistema genera el numero y lo marca para actualizar.
            $table->boolean('es_provisional')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        // CIE-10: la estructura queda lista; los datos se importan desde el archivo oficial que entregue el cliente.
        Schema::create('cie10', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 10)->unique();
            $table->string('descripcion', 500);
            $table->char('sexo_aplica', 1)->nullable(); // M, F o null (ambos)
            $table->unsignedSmallInteger('edad_minima')->nullable(); // anios
            $table->unsignedSmallInteger('edad_maxima')->nullable(); // anios
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index('descripcion');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cie10');
        Schema::dropIfExists('tipos_documento');
    }
};
