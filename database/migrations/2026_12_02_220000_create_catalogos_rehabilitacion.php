<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4b.1 — Catalogos de rehabilitacion. Solo crea tablas nuevas (aditivo, D9).
 * Las tablas heredadas `objetivos`, `actividades`, `respuestas` y `asignaciones_objetivos` no se tocan.
 * Ningun catalogo se borra: se desactiva con `activo` (REH-02).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Areas de intervencion ampliables (REH-03). Se siembran las 5 de F2.
        Schema::create('areas_intervencion', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('nombre')->unique();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        // Objetivos terapeuticos (REH-02). Clave real (area, codigo): los codigos se repiten entre areas.
        Schema::create('objetivos_rehabilitacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained('areas_intervencion')->restrictOnDelete();
            $table->string('codigo', 30);
            $table->text('descripcion');
            // Marca "†" o "*" de F2, guardada tal cual (significado pendiente, N14).
            $table->string('marca', 5)->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['area_id', 'codigo']);
            $table->index(['area_id', 'activo', 'orden']);
        });

        // Canal de aprendizaje (REH-06, hoja CANAL de F2).
        Schema::create('canales_aprendizaje', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->text('descripcion')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        // Nivel de funcionalidad (REH-06, hoja FUNCIONALIDAD de F2).
        Schema::create('niveles_funcionalidad', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        // Modalidades de horas al mes (AGE-01, N5; decision 49).
        Schema::create('modalidades_horas', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('horas_mes')->unique();
            $table->string('nombre');
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        // Consultorios por sede (AGE-04, AGE-08). La capacidad propia, si existe, prevalece sobre el parametro.
        Schema::create('consultorios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sede_id')->constrained('sedes')->restrictOnDelete();
            $table->string('nombre');
            $table->unsignedSmallInteger('capacidad_maxima')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['sede_id', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultorios');
        Schema::dropIfExists('modalidades_horas');
        Schema::dropIfExists('niveles_funcionalidad');
        Schema::dropIfExists('canales_aprendizaje');
        Schema::dropIfExists('objetivos_rehabilitacion');
        Schema::dropIfExists('areas_intervencion');
    }
};
