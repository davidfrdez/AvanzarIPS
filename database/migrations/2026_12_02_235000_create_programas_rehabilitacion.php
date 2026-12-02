<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4b.3 — Programa de rehabilitacion por paciente (REH-04/06/07). Solo tablas nuevas (aditivo, D9).
 * Un programa pertenece a un episodio de rehabilitacion y tiene versiones: borrador -> vigente -> reemplazado.
 * Hay a lo sumo un borrador y un vigente por episodio (se controla en el servicio con bloqueo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('episodio_id')->constrained('episodios')->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->foreignId('programa_anterior_id')->nullable()->constrained('programas')->restrictOnDelete();
            $table->string('estado', 12)->default('borrador'); // borrador | vigente | reemplazado
            $table->foreignId('modalidad_id')->nullable()->constrained('modalidades_horas')->restrictOnDelete();
            $table->foreignId('canal_id')->nullable()->constrained('canales_aprendizaje')->restrictOnDelete();
            $table->foreignId('nivel_funcionalidad_id')->nullable()->constrained('niveles_funcionalidad')->restrictOnDelete();
            $table->text('observaciones')->nullable();
            $table->foreignId('autor_id')->constrained('usuarios')->restrictOnDelete();
            // Copia de los catalogos al firmar (nombre y texto), para que el programa firmado no cambie si se edita el catalogo.
            $table->json('resumen')->nullable();
            $table->date('vigente_desde')->nullable();
            $table->date('revisar_en')->nullable();
            $table->dateTime('firmado_at')->nullable();
            $table->json('sello')->nullable();
            $table->char('firma_hash', 64)->nullable();
            $table->dateTime('reemplazado_at')->nullable();
            $table->timestamps();

            $table->unique(['episodio_id', 'version']);
            $table->index(['paciente_id', 'estado']);
        });

        Schema::create('programa_objetivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programa_id')->constrained('programas')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('areas_intervencion')->restrictOnDelete();
            $table->foreignId('objetivo_id')->constrained('objetivos_rehabilitacion')->restrictOnDelete();
            // Codigo y texto del catalogo al momento de escribir el programa (no cambian si se edita el catalogo).
            $table->string('codigo', 30);
            $table->text('descripcion');
            $table->unsignedSmallInteger('orden');
            $table->timestamps();

            $table->unique(['programa_id', 'objetivo_id']);
            $table->index(['programa_id', 'area_id', 'orden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programa_objetivos');
        Schema::dropIfExists('programas');
    }
};
