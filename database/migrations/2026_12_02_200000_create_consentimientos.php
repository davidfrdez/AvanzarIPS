<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 4a.5: consentimientos con plantillas versionadas (HC-04, N10) y registro firmado (HC-05, PAC-08).
 * Las plantillas se crean SIN texto: el texto vigente lo entrega el cliente (N10). Tablas nuevas; la tabla
 * heredada `consentimientos_legales` no se toca (D9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consentimiento_plantillas', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 40)->unique();
            $t->string('nombre', 150);
            $t->string('servicio', 20)->nullable(); // rehabilitacion | consulta_externa | null = ambos
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });

        Schema::create('consentimiento_versiones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plantilla_id')->constrained('consentimiento_plantillas')->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->longText('texto');
            $t->char('texto_hash', 64);
            $t->string('estado', 12)->default('borrador'); // borrador | publicada | retirada
            $t->dateTime('publicada_at')->nullable();
            $t->foreignId('publicada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['plantilla_id', 'version']);
        });

        Schema::create('consentimientos_firmados', function (Blueprint $t) {
            $t->id();
            $t->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $t->foreignId('episodio_id')->nullable()->constrained('episodios')->restrictOnDelete();
            $t->foreignId('version_id')->constrained('consentimiento_versiones')->restrictOnDelete();
            $t->char('texto_hash', 64); // copia del hash del texto aceptado
            $t->string('estado', 12); // firmado | no_firmado | revocado
            $t->string('firmante_tipo', 12); // paciente | responsable
            $t->foreignId('responsable_id')->nullable()->constrained('responsables')->restrictOnDelete();
            // Copia de los datos del firmante al momento de firmar (no cambia si luego se edita el responsable).
            $t->string('firmante_nombre', 200);
            $t->string('firmante_documento', 40)->nullable();
            $t->string('firmante_parentesco', 60)->nullable();
            $t->longText('firma_imagen')->nullable(); // PNG cifrado (cast encrypted)
            $t->string('observacion', 500)->nullable(); // motivo de "no firma"
            $t->dateTime('registrado_at');
            $t->foreignId('registrado_por')->constrained('usuarios')->restrictOnDelete();
            $t->foreignId('pdf_adjunto_id')->nullable()->constrained('adjuntos')->restrictOnDelete();
            $t->char('pdf_hash', 64)->nullable();
            $t->char('registro_hash', 64);
            $t->dateTime('revocado_at')->nullable();
            $t->string('motivo_revocacion', 500)->nullable();
            $t->foreignId('revocado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->timestamps();
            $t->index(['paciente_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consentimientos_firmados');
        Schema::dropIfExists('consentimiento_versiones');
        Schema::dropIfExists('consentimiento_plantillas');
    }
};
