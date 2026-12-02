<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4b.5 — Check-in y asignacion en vivo (AGE-03..08). Aditivo (D9): tabla nueva `asignaciones` y dos columnas
 * nullable en `sesiones` para la llegada. Una asignacion por sesion; mover = actualizar (auditado); retirar = dejar
 * sin profesional. Nada se borra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sesiones', function (Blueprint $table) {
            $table->timestamp('llegada_at')->nullable()->after('estado');
            $table->foreignId('llegada_por')->nullable()->after('llegada_at')->constrained('usuarios')->restrictOnDelete();
        });

        Schema::create('asignaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sesion_id')->unique()->constrained('sesiones')->restrictOnDelete();
            $table->foreignId('profesional_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('consultorio_id')->nullable()->constrained('consultorios')->restrictOnDelete();
            $table->string('grupo', 30)->nullable();
            $table->foreignId('asignado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamps();
            $table->index('profesional_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asignaciones');
        Schema::table('sesiones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('llegada_por');
            $table->dropColumn('llegada_at');
        });
    }
};
