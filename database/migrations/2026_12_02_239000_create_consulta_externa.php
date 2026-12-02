<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4c.1–4c.3 — Consulta externa: citas, controles sugeridos y ordenes de remision a rehabilitacion
 * (AGE-11, CEX-01, CEX-03). Solo tablas nuevas (aditivo, D9): las heredadas `citas`, `consultas_especialistas` y
 * `ordenes_medicas` no se tocan. La consulta en si es un documento de la HC (formato CONSULTA_EXTERNA, N1).
 * Ningun registro se borra: las citas cambian de estado, los controles se descartan y las ordenes se anulan.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Estados: programada, confirmada, atendida, no_asistio, cancelada, reprogramada.
        Schema::create('citas_consulta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('episodio_id')->constrained('episodios')->restrictOnDelete();
            $table->foreignId('sede_id')->nullable()->constrained('sedes')->restrictOnDelete();
            $table->foreignId('especialista_id')->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('especialidad_id')->nullable()->constrained('especialidades')->restrictOnDelete();
            $table->date('fecha');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->string('motivo', 500)->nullable(); // motivo administrativo de la cita, no clinico
            $table->string('estado', 15)->default('programada');
            $table->text('motivo_estado')->nullable(); // cancelacion, inasistencia o reprogramacion
            $table->timestamp('confirmada_at')->nullable();
            $table->foreignId('reprogramada_de_id')->nullable()->constrained('citas_consulta')->restrictOnDelete();
            $table->foreignId('hc_documento_id')->nullable()->unique()->constrained('hc_documentos')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamps();

            $table->index(['especialista_id', 'fecha']);
            $table->index(['fecha', 'sede_id', 'estado']);
            $table->index(['paciente_id', 'fecha']);
        });

        // Control sugerido por el especialista al cerrar la consulta. No se agenda solo.
        Schema::create('controles_consulta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('episodio_id')->constrained('episodios')->restrictOnDelete();
            $table->foreignId('cita_origen_id')->unique()->constrained('citas_consulta')->restrictOnDelete();
            $table->foreignId('especialista_id')->constrained('usuarios')->restrictOnDelete();
            $table->date('fecha_sugerida');
            $table->string('nota', 500)->nullable();
            $table->string('estado', 12)->default('pendiente'); // pendiente | agendado | descartado
            $table->foreignId('cita_agendada_id')->nullable()->constrained('citas_consulta')->restrictOnDelete();
            $table->text('motivo_descarte')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamps();

            $table->index(['estado', 'fecha_sugerida']);
        });

        // Orden de programa de rehabilitacion (CEX-03): la IPS ordena las horas; la EPS autoriza despues (4b.4).
        Schema::create('ordenes_programa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('episodio_origen_id')->constrained('episodios')->restrictOnDelete();
            $table->foreignId('hc_documento_id')->constrained('hc_documentos')->restrictOnDelete(); // consulta firmada
            $table->unsignedSmallInteger('horas_ordenadas');
            $table->text('observaciones')->nullable();
            $table->string('estado', 10)->default('pendiente'); // pendiente | atendida | anulada
            $table->foreignId('episodio_destino_id')->nullable()->constrained('episodios')->restrictOnDelete();
            $table->foreignId('autor_id')->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('atendida_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('atendida_at')->nullable();
            $table->foreignId('anulada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('anulada_at')->nullable();
            $table->text('motivo_anulacion')->nullable();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
            $table->index('paciente_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordenes_programa');
        Schema::dropIfExists('controles_consulta');
        Schema::dropIfExists('citas_consulta');
    }
};
