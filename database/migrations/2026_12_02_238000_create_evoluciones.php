<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4b.6 — Evolucion por sesion (EVO-01..07, 09). Solo tablas nuevas (aditivo, D9); `terapias` y
 * `resultados_terapias` heredadas no se tocan.
 * - `evoluciones`: borrador -> firmada -> (anulada con motivo). Una evolucion no anulada por sesion (servicio).
 * - `evolucion_objetivos`: una fila por objetivo del programa vigente, con apoyo, una actividad y logra / no logra.
 * - `plantillas_evolucion`: texto fijo con campos {{campo}} por objetivo o area (EVO-03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evoluciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sesion_id')->constrained('sesiones')->restrictOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('episodio_id')->constrained('episodios')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('areas_intervencion')->restrictOnDelete();
            $table->foreignId('programa_id')->constrained('programas')->restrictOnDelete();
            $table->unsignedInteger('numero_sesion')->nullable(); // consecutivo por episodio y area, al firmar
            $table->string('tipo', 12)->default('individual'); // individual | grupal
            $table->boolean('sin_novedad')->default(false);
            $table->text('observaciones')->nullable();
            $table->string('estado', 12)->default('borrador'); // borrador | firmada | anulada
            $table->foreignId('autor_id')->constrained('usuarios')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1); // control de edicion concurrente (EVO-09)
            $table->timestamp('firmado_at')->nullable();
            $table->json('sello')->nullable();
            $table->string('firma_hash', 64)->nullable();
            $table->timestamp('anulada_at')->nullable();
            $table->foreignId('anulada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->text('motivo_anulacion')->nullable();
            $table->timestamps();
            $table->index(['sesion_id', 'estado']);
            $table->index(['paciente_id', 'area_id', 'estado']);
            $table->index(['episodio_id', 'area_id', 'numero_sesion']);
        });

        Schema::create('evolucion_objetivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evolucion_id')->constrained('evoluciones')->restrictOnDelete();
            $table->foreignId('programa_objetivo_id')->constrained('programa_objetivos')->restrictOnDelete();
            $table->foreignId('objetivo_id')->constrained('objetivos_rehabilitacion')->restrictOnDelete();
            $table->string('codigo', 30);
            $table->text('descripcion');
            $table->string('apoyo', 150)->nullable();
            $table->text('actividad')->nullable();
            $table->string('logro', 10)->nullable(); // logra | no_logra
            $table->unsignedSmallInteger('orden')->default(1);
            $table->timestamps();
            $table->unique(['evolucion_id', 'programa_objetivo_id']);
        });

        Schema::create('plantillas_evolucion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->nullable()->constrained('areas_intervencion')->restrictOnDelete();
            $table->foreignId('objetivo_id')->nullable()->constrained('objetivos_rehabilitacion')->restrictOnDelete();
            $table->string('nombre', 120);
            $table->text('texto');
            $table->boolean('activo')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamps();
            $table->index(['area_id', 'objetivo_id', 'activo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plantillas_evolucion');
        Schema::dropIfExists('evolucion_objetivos');
        Schema::dropIfExists('evoluciones');
    }
};
