<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 4a.6: escalas aplicadas (WeeFIM; otras quedan para N15). Tabla nueva; `escalas_weefim` heredada no se toca (D9). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escalas_aplicadas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('historia_clinica_id')->constrained('historias_clinicas')->restrictOnDelete();
            $t->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $t->foreignId('episodio_id')->nullable()->constrained('episodios')->restrictOnDelete();
            $t->string('tipo', 30); // weefim
            $t->date('fecha_aplicacion');
            $t->json('puntajes');
            $t->json('resultado'); // calculado en el servidor
            $t->text('observaciones')->nullable();
            $t->foreignId('profesional_id')->constrained('usuarios')->restrictOnDelete();
            $t->dateTime('firmado_at');
            $t->json('sello');
            $t->char('firma_hash', 64);
            $t->timestamps();
            $t->index(['paciente_id', 'tipo', 'fecha_aplicacion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('escalas_aplicadas');
    }
};
