<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 4a.4: HC unica (HC-01), formatos versionados (HC-11), documentos clinicos con firma sellada (HC-02/06),
 * inmutabilidad y notas de aclaracion (HC-03). Solo tablas y columnas nuevas (D9).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Datos del sello de firma (HC-06: nombre, documento y profesion/cargo, como en F1).
        Schema::table('usuarios', function (Blueprint $t) {
            $t->string('documento_identidad', 20)->nullable()->after('correo');
            $t->string('profesion', 120)->nullable()->after('documento_identidad');
        });

        Schema::create('formatos', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 40)->unique();
            $t->string('nombre', 150);
            $t->string('tipo_documento', 40); // tipo de hc_documento que genera (ingreso_clinico, ...)
            $t->string('servicio', 20)->nullable(); // rehabilitacion | consulta_externa | null = ambos
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });

        Schema::create('formato_versiones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('formato_id')->constrained('formatos')->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->json('esquema');
            $t->string('estado', 12)->default('borrador'); // borrador | publicada | retirada
            $t->dateTime('publicada_at')->nullable();
            $t->foreignId('publicada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['formato_id', 'version']);
        });

        Schema::create('historias_clinicas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('paciente_id')->unique()->constrained('pacientes')->restrictOnDelete();
            $t->dateTime('abierta_at');
            $t->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('hc_documentos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('historia_clinica_id')->constrained('historias_clinicas')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $t->foreignId('episodio_id')->nullable()->constrained('episodios')->restrictOnDelete();
            $t->foreignId('formato_version_id')->constrained('formato_versiones')->restrictOnDelete();
            $t->string('tipo', 40);
            $t->foreignId('autor_id')->constrained('usuarios')->restrictOnDelete();
            $t->string('estado', 12)->default('borrador'); // borrador | firmado
            $t->json('contenido');
            $t->dateTime('firmado_at')->nullable();
            $t->json('sello')->nullable(); // nombre, documento, profesion, rol, fecha_hora
            $t->char('firma_hash', 64)->nullable(); // SHA-256 de contenido + sello
            $t->timestamps();
            $t->index(['paciente_id', 'tipo', 'estado']);
        });

        Schema::create('hc_notas_aclaracion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hc_documento_id')->constrained('hc_documentos')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $t->foreignId('autor_id')->constrained('usuarios')->restrictOnDelete();
            $t->text('texto');
            $t->dateTime('firmado_at');
            $t->json('sello');
            $t->char('firma_hash', 64);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hc_notas_aclaracion');
        Schema::dropIfExists('hc_documentos');
        Schema::dropIfExists('historias_clinicas');
        Schema::dropIfExists('formato_versiones');
        Schema::dropIfExists('formatos');
        Schema::table('usuarios', function (Blueprint $t) {
            $t->dropColumn(['documento_identidad', 'profesion']);
        });
    }
};
