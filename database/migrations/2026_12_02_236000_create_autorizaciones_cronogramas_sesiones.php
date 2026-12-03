<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4b.4 — Autorizaciones de horas, cronograma mensual y sesiones (AGE-01/02). Solo tablas nuevas (aditivo, D9).
 * La tabla heredada `citas` no se toca. Ningun registro se borra: autorizaciones se anulan y sesiones cambian de estado.
 */
return new class extends Migration
{
    public function up(): void
    {
        // La IPS ordena, la EPS autoriza: base de la facturacion (4c).
        Schema::create('autorizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('episodio_id')->constrained('episodios')->restrictOnDelete();
            $table->foreignId('eps_id')->nullable()->constrained('eps')->restrictOnDelete();
            $table->string('numero', 50);
            $table->unsignedSmallInteger('horas_autorizadas');
            $table->string('cups', 20)->nullable(); // texto libre hasta resolver N3
            $table->date('vigencia_desde');
            $table->date('vigencia_hasta');
            $table->text('observaciones')->nullable();
            $table->string('estado', 10)->default('activa'); // activa | anulada
            $table->text('motivo_anulacion')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['episodio_id', 'numero']);
            // Nombre explicito: el generado (69 caracteres) supera el limite de 64 de MySQL (Etapa 6, D16).
            $table->index(['episodio_id', 'estado', 'vigencia_desde', 'vigencia_hasta'], 'autorizaciones_episodio_estado_vigencia_index');
        });

        // Un cronograma por episodio y mes; los dias cambian cada mes (AGE-01).
        Schema::create('cronogramas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('episodio_id')->constrained('episodios')->restrictOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('mes');
            $table->json('dias'); // L, M, X, J, V
            $table->time('hora_inicio');
            $table->unsignedTinyInteger('sesiones_por_dia');
            $table->text('observaciones')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['episodio_id', 'anio', 'mes']);
            $table->index(['anio', 'mes']);
        });

        // Sesion de rehabilitacion. Estados: programada, presente, en_curso, atendida, no_asistio, cancelada, reprogramada.
        Schema::create('sesiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cronograma_id')->constrained('cronogramas')->restrictOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('episodio_id')->constrained('episodios')->restrictOnDelete();
            $table->foreignId('sede_id')->nullable()->constrained('sedes')->restrictOnDelete();
            $table->date('fecha');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->string('estado', 15)->default('programada');
            $table->text('motivo')->nullable();
            $table->foreignId('reprogramada_de_id')->nullable()->constrained('sesiones')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamps();

            $table->index(['fecha', 'sede_id', 'estado']);
            $table->index(['paciente_id', 'fecha']);
            $table->index(['cronograma_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sesiones');
        Schema::dropIfExists('cronogramas');
        Schema::dropIfExists('autorizaciones');
    }
};
