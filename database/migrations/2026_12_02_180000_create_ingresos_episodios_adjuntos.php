<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 4a.3: ingreso administrativo (paso 1 de N19), checklist de documentos con adjuntos y episodios de atencion.
 * Solo crea tablas nuevas (D9). Campos tomados del formato F1 "INGRESO DE PACIENTES" (02-analisis-formatos.md);
 * la parte narrativa de F1 (estado del paciente, historia terapeutica...) es clinica y va a la HC (4a.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documentos_ingreso', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 30)->unique();
            $t->string('nombre', 150)->unique();
            $t->unsignedSmallInteger('orden')->default(0);
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });

        Schema::create('adjuntos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('paciente_id')->nullable()->constrained('pacientes')->restrictOnDelete();
            $t->nullableMorphs('propietario');
            $t->string('disco', 30);
            $t->string('ruta', 255);
            $t->string('nombre_original', 255);
            $t->string('mime', 100);
            $t->unsignedBigInteger('tamano');
            $t->char('hash', 64);
            $t->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('ingresos', function (Blueprint $t) {
            $t->id();
            // PAC-01: un solo ingreso por paciente en la institucion.
            $t->foreignId('paciente_id')->unique()->constrained('pacientes')->restrictOnDelete();
            $t->dateTime('fecha_ingreso');
            $t->string('servicio_destino', 20); // rehabilitacion | consulta_externa | ambos
            $t->text('motivo_consulta')->nullable();
            // Datos de la orden de remision, transcritos por Admision tal como en F1.
            $t->foreignId('cie10_id')->nullable()->constrained('cie10')->restrictOnDelete();
            $t->string('diagnostico_orden', 500)->nullable();
            $t->unsignedSmallInteger('horas_ordenadas')->nullable(); // horas mensuales ordenadas
            $t->date('fecha_orden_medica')->nullable();
            $t->string('ips_ordenadora', 150)->nullable();
            $t->boolean('usa_ruta')->default(false);
            $t->string('jornada', 3)->nullable(); // M | T | MT
            $t->json('dias')->nullable(); // subconjunto de L, M, X, J, V
            $t->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('ingreso_documentos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ingreso_id')->constrained('ingresos')->restrictOnDelete();
            $t->foreignId('documento_ingreso_id')->constrained('documentos_ingreso')->restrictOnDelete();
            $t->string('estado', 2)->nullable(); // SI | NO | NA; null = sin revisar
            $t->foreignId('adjunto_id')->nullable()->constrained('adjuntos')->restrictOnDelete();
            $t->string('observacion', 255)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['ingreso_id', 'documento_ingreso_id']);
        });

        Schema::create('episodios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $t->foreignId('ingreso_id')->nullable()->constrained('ingresos')->restrictOnDelete();
            $t->string('servicio', 20); // rehabilitacion | consulta_externa
            $t->string('estado', 15)->default('activo'); // activo | en_pausa | cerrado
            $t->dateTime('abierto_at');
            $t->dateTime('cerrado_at')->nullable();
            $t->string('motivo_cierre', 500)->nullable();
            $t->foreignId('origen_episodio_id')->nullable()->constrained('episodios')->restrictOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->timestamps();
            $t->index(['paciente_id', 'servicio', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('episodios');
        Schema::dropIfExists('ingreso_documentos');
        Schema::dropIfExists('ingresos');
        Schema::dropIfExists('adjuntos');
        Schema::dropIfExists('documentos_ingreso');
    }
};
